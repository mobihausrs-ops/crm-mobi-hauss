<?php
// Lote 2 (v1.2.0), item 2.4: limite de desconto sem aprovação (Configurações > Padrões de venda, padrão 5%).
// O percentual é sempre calculado aqui no servidor (desconto ÷ valor), nunca vem do navegador. Proposta do vendedor
// com desconto acima do limite fica como rascunho com aprovacao_status = 'pendente': não pode ser enviada, não gera
// link e não pode ser aceita online até o gestor aprovar. O gestor aprova ou recusa com um clique; aprovada, ela passa
// a enviada (substitui as anteriores e reinicia os follow-ups). Proposta salva pelo gestor já nasce aprovada.
declare(strict_types=1);

final class DescontoAprovacao
{
    public const CHAVE = 'desconto_max_percent';
    public const PADRAO = 5.0;

    public static function limite(): float
    {
        $v = ConfiguracaoRepository::get(self::CHAVE);
        if ($v === null || !is_numeric($v)) {
            return self::PADRAO;
        }
        return max(0.0, min(100.0, (float) $v));
    }

    /** Desconto em % do valor (2 casas). */
    public static function percentual(string $valor, string $desconto): float
    {
        $v = (float) $valor;
        return $v > 0 ? round((float) $desconto / $v * 100, 2) : 0.0;
    }

    public static function acimaDoLimite(float $percentual): bool
    {
        return $percentual > self::limite() + 0.000001;
    }

    /** Pendente ou recusada: não pode ser enviada, gerar link nem ser aceita. */
    public static function bloqueada(array $p): bool
    {
        return in_array($p['aprovacao_status'] ?? null, ['pendente', 'recusada'], true);
    }

    /** Propostas aguardando o gestor (tela de aprovações), da mais antiga para a mais nova. */
    public static function pendentes(): array
    {
        return Db::todas(
            "SELECT p.id, p.oportunidade_id, p.versao, p.valor, p.desconto, p.valor_final, p.desconto_percentual, p.criado_em,
                    c.nome AS cliente, u.nome AS vendedor, f.nome AS funil
             FROM propostas p JOIN oportunidades o ON o.id = p.oportunidade_id JOIN contatos c ON c.id = o.contato_id
             JOIN funis f ON f.id = o.funil_id LEFT JOIN usuarios u ON u.id = o.vendedor_id
             WHERE p.aprovacao_status = 'pendente' AND o.excluido_em IS NULL ORDER BY p.criado_em LIMIT 200"
        );
    }

    public static function contarPendentes(): int
    {
        return (int) Db::valor("SELECT COUNT(*) FROM propostas p JOIN oportunidades o ON o.id = p.oportunidade_id WHERE p.aprovacao_status = 'pendente' AND o.excluido_em IS NULL");
    }

    /** Avisa os gestores de uma proposta nova aguardando aprovação. */
    public static function avisarGestores(int $oportunidadeId, int $propostaId, int $versao, float $pct): void
    {
        foreach (Automacoes::gestores() as $g) {
            NotificacaoRepository::criar((int) $g['id'], 'desconto', 'Desconto de ' . self::pct($pct) . ' na proposta v' . $versao . ' aguarda sua aprovação.',
                '/propostas/aprovacoes', 'desc_pend:' . $propostaId . ':' . (int) $g['id'], $oportunidadeId);
        }
    }

    /**
     * Gestor decide ($aprovar true/false). Só proposta pendente; a linha fica travada na transação (dois cliques ou dois
     * gestores ao mesmo tempo não decidem duas vezes). Devolve a versão.
     */
    public static function decidir(int $oportunidadeId, int $propostaId, bool $aprovar, int $gestorId): int
    {
        $versao = Db::transacao(static function () use ($oportunidadeId, $propostaId, $aprovar, $gestorId): int {
            Db::valor('SELECT id FROM oportunidades WHERE id = ? FOR UPDATE', [$oportunidadeId]);
            $p = Db::linha('SELECT * FROM propostas WHERE id = ? AND oportunidade_id = ? FOR UPDATE', [$propostaId, $oportunidadeId]);
            if (!$p || $p['aprovacao_status'] !== 'pendente') {
                throw new ErroValidacao('Esta proposta não está aguardando aprovação (outra pessoa já decidiu?).');
            }
            $d = ['aprovacao_status' => $aprovar ? 'aprovada' : 'recusada', 'aprovacao_por' => $gestorId, 'aprovacao_em' => agora_utc()];
            if ($aprovar) {
                // Pedido do vendedor era enviar: aprovada, segue como enviada hoje (substitui as versões enviadas antes)
                $d += ['status' => 'enviada', 'enviada_em' => agora_utc()];
            }
            PropostaRepository::atualizar($propostaId, $d);
            if ($aprovar) {
                PropostaRepository::substituirAnteriores($oportunidadeId, (int) $p['versao']);
                OportunidadeService::sincronizarOrcamento($oportunidadeId);
            }
            return (int) $p['versao'];
        });
        if ($aprovar) {
            Eventos::aoSalvarProposta($oportunidadeId);
        }
        $p = Db::linha('SELECT p.desconto_percentual, p.criado_por, o.vendedor_id FROM propostas p JOIN oportunidades o ON o.id = p.oportunidade_id WHERE p.id = ?', [$propostaId]);
        Auditoria::registrar($aprovar ? 'desconto_aprovado' : 'desconto_recusado', 'propostas', $propostaId, [
            'oportunidade_id' => $oportunidadeId, 'versao' => $versao, 'desconto_percentual' => $p['desconto_percentual'] ?? null, 'limite' => self::limite(),
        ], $gestorId);
        $texto = $aprovar
            ? 'Desconto da proposta v' . $versao . ' aprovado. A proposta está como enviada: gere o link para o cliente na ficha.'
            : 'Desconto da proposta v' . $versao . ' recusado pelo gestor. Faça uma nova versão com desconto menor.';
        $avisar = array_unique(array_filter([(int) ($p['vendedor_id'] ?? 0), (int) ($p['criado_por'] ?? 0)]));
        foreach ($avisar as $u) {
            if ($u !== $gestorId) {
                NotificacaoRepository::criar($u, 'desconto', $texto, '/oportunidades/' . $oportunidadeId, 'desc_dec:' . $propostaId . ':' . $u, $oportunidadeId);
            }
        }
        return $versao;
    }

    public static function pct(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',') . '%';
    }
}
