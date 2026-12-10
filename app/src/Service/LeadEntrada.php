<?php
// Lote 3 (v1.3.0): entrada de lead sem usuário logado (formulário do site, 3.3, e Lead Ads da Meta, 3.4).
// Mesma regra do cadastro rápido (LeadRapido): WhatsApp normalizado e comparado com e sem o 9º dígito (Telefone),
// trava por número, contato existente é reaproveitado. Contato que já tem lead ABERTO não ganha lead novo: entra uma
// anotação no lead existente (não conta como resposta) e o vendedor recebe uma notificação interna.
// Lead novo: 1º funil ativo e 1ª etapa aberta, vendedor padrão (VendedorPadrao), origem pelo id configurado.
// Nunca envia mensagem ao cliente.
declare(strict_types=1);

final class LeadEntrada
{
    /**
     * $d: nome, whatsapp (E.164), email, cidade, mensagem, origem_id, campanha_id, conjunto_id, anuncio_id, rotulo
     * ("formulário do site"), chave (para a notificação), consentimento (['versao','ip','navegador','pagina'] ou null).
     * Devolve ['id' => oportunidade, 'novo' => bool].
     */
    public static function registrar(array $d): array
    {
        $whats = (string) $d['whatsapp'];
        $funilId = (int) Db::valor('SELECT id FROM funis WHERE ativo = 1 ORDER BY ordem, id LIMIT 1');
        $etapa = $funilId ? Db::linha("SELECT id FROM etapas WHERE funil_id = ? AND ativa = 1 AND tipo = 'aberta' ORDER BY ordem, id LIMIT 1", [$funilId]) : null;
        if (!$etapa) {
            throw new ErroValidacao('Nenhum funil ativo com etapa aberta.');
        }
        $rotulo = (string) $d['rotulo'];
        $msg = trim((string) ($d['mensagem'] ?? ''));
        Telefone::travar($whats);
        try {
            $contato = ContatoRepository::buscarPorWhatsapp($whats);
            $aberta = $contato ? OportunidadeRepository::abertaDoContato((int) $contato['id']) : null;
            if ($aberta) {
                $id = (int) $aberta['id'];
                AnotacaoRepository::criar($id, null, null, mb_substr('Novo contato pelo ' . $rotulo . ($msg !== '' ? ': ' . $msg : '.'), 0, 2000), null, false);
                self::consentimento((int) $contato['id'], $id, $d['consentimento'] ?? null);
                self::avisar($id, 'Lead que já estava aberto voltou pelo ' . $rotulo . ': ' . $contato['nome'], (string) $d['chave'] . ':existente');
                Auditoria::registrar('lead_entrada_existente', 'oportunidades', $id, ['canal' => $rotulo], null);
                return ['id' => $id, 'novo' => false];
            }
            $agora = agora_utc();
            $id = Db::transacao(static function () use ($contato, $d, $whats, $funilId, $etapa, $msg, $rotulo, $agora): int {
                $contatoId = $contato ? (int) $contato['id'] : ContatoRepository::criar([
                    'nome' => mb_substr((string) $d['nome'], 0, 150),
                    'whatsapp' => $whats,
                    'whatsapp_variante' => Telefone::variante($whats),
                    'email' => ($d['email'] ?? '') !== '' ? mb_substr((string) $d['email'], 0, 190) : null,
                    'cidade' => ($d['cidade'] ?? '') !== '' ? mb_substr((string) $d['cidade'], 0, 100) : null,
                    'consentimento_origem' => mb_substr(ucfirst($rotulo), 0, 120),
                ]);
                $id = OportunidadeRepository::criar([
                    'contato_id' => $contatoId,
                    'funil_id' => $funilId,
                    'etapa_id' => (int) $etapa['id'],
                    'vendedor_id' => VendedorPadrao::id(),
                    'origem_id' => ($d['origem_id'] ?? null) ?: null,
                    'tipo_produto_id' => Db::valor('SELECT tipo_produto_id FROM funis WHERE id = ?', [$funilId]),
                    'primeira_mensagem_em' => $agora,
                    'campanha_id' => $d['campanha_id'] ?? null,
                    'conjunto_id' => $d['conjunto_id'] ?? null,
                    'anuncio_id' => $d['anuncio_id'] ?? null,
                    'atribuicao_tipo' => 'nenhuma',
                ]);
                AnotacaoRepository::registrarEtapa($id, null, (int) $etapa['id'], null);
                AnotacaoRepository::criar($id, null, null, mb_substr('Lead pelo ' . $rotulo . ($msg !== '' ? '. Mensagem: ' . $msg : '.'), 0, 2000), null, false);
                self::consentimento($contatoId, $id, $d['consentimento'] ?? null);
                return $id;
            });
        } finally {
            Telefone::destravar($whats);
        }
        Auditoria::registrar('lead_entrada', 'oportunidades', $id, ['canal' => $rotulo, 'contato_existente' => (bool) $contato, 'campanha' => $d['campanha_id'] ?? null], null);
        $op = Db::linha('SELECT * FROM oportunidades WHERE id = ?', [$id]);
        Eventos::aoMudarEtapa($op, null, EtapaRepository::buscar((int) $etapa['id']));
        self::avisar($id, 'Novo lead pelo ' . $rotulo . ': ' . $d['nome'], (string) $d['chave']);
        return ['id' => $id, 'novo' => true];
    }

    /** Origem pelo id gravado pela migration 016 (o gestor pode renomear o texto); senão "Outro". */
    public static function origemId(string $chave): ?int
    {
        $id = (int) ConfiguracaoRepository::get($chave, '0');
        if ($id > 0 && Db::valor("SELECT 1 FROM listas WHERE id = ? AND tipo = 'origem'", [$id])) {
            return $id;
        }
        $outro = Db::valor("SELECT id FROM listas WHERE tipo = 'origem' AND valor = 'Outro' LIMIT 1");
        return $outro !== null ? (int) $outro : null;
    }

    private static function consentimento(int $contatoId, int $opId, ?array $c): void
    {
        if ($c === null) {
            return;
        }
        Db::q(
            'INSERT INTO lead_consentimentos (contato_id, oportunidade_id, origem, texto_versao, ip, navegador, pagina, consentido_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$contatoId, $opId, 'site', mb_substr((string) $c['versao'], 0, 20), mb_substr((string) $c['ip'], 0, 45), mb_substr((string) $c['navegador'], 0, 255), mb_substr((string) $c['pagina'], 0, 255) ?: null, agora_utc()]
        );
    }

    /** Notificação interna ao vendedor do lead (sem vendedor: gestores). Não envia nada ao cliente. */
    private static function avisar(int $opId, string $texto, string $chave): void
    {
        $vend = Db::valor('SELECT vendedor_id FROM oportunidades WHERE id = ?', [$opId]);
        $para = $vend !== null ? [(int) $vend] : array_map(static fn($g) => (int) $g['id'], Automacoes::gestores());
        foreach ($para as $u) {
            NotificacaoRepository::criar($u, 'lead_novo', mb_substr($texto, 0, 255), '/oportunidades/' . $opId, mb_substr($chave . ':' . $u, 0, 150), $opId);
        }
    }
}
