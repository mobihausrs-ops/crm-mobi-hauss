<?php
// Lote 1 (v1.1.0), item 1.2: cadastro rápido no celular (nome, WhatsApp e a 1ª mensagem colada do cliente).
// Pela 1ª mensagem, detecta a campanha pela frase inicial (atribuicao_tipo = frase) e marca a origem Meta Ads
// (WhatsApp); sem frase reconhecida, a origem fica "Outro" e o lead aparece na lista "leads sem origem" da
// conferência diária. Não duplica: o WhatsApp é comparado com e sem o 9º dígito (Telefone::variante).
// A 1ª mensagem vira anotação que NÃO conta como resposta (o alerta de 10 min continua valendo para o vendedor).
declare(strict_types=1);

final class LeadRapido
{
    /** Devolve ['id' => int, 'campanha' => ?string] ou ['existe' => int, 'visivel' => bool]. */
    public static function criar(array $d, int $usuarioId): array
    {
        $nome = trim((string) ($d['nome'] ?? ''));
        $whats = Telefone::normalizar((string) ($d['whatsapp'] ?? ''));
        $msg = trim((string) ($d['mensagem'] ?? ''));
        $erros = [];
        if ($nome === '') {
            $erros[] = 'informe o nome';
        }
        if ($whats === null) {
            $erros[] = 'informe um WhatsApp válido com DDD';
        }
        if ($erros) {
            throw new ErroValidacao('Confira: ' . implode(', ', $erros) . '.');
        }
        $attr = $msg !== '' ? AtribuicaoFrase::detectar($msg) : null;
        $linhaId = $attr['linha_id'] ?? null;
        $funis = OportunidadeService::funilSugeridoPorLinha();
        $funilId = $linhaId !== null && isset($funis[$linhaId]) ? (int) $funis[$linhaId] : 0;
        if (!$funilId) {
            $funilId = (int) Db::valor('SELECT id FROM funis WHERE ativo = 1 ORDER BY ordem, id LIMIT 1');
        }
        $etapa = $funilId ? Db::linha("SELECT id FROM etapas WHERE funil_id = ? AND ativa = 1 AND tipo = 'aberta' ORDER BY ordem, id LIMIT 1", [$funilId]) : null;
        if (!$etapa) {
            throw new ErroValidacao('Nenhum funil ativo com etapa aberta. Confira em Configurações > Funis e etapas.');
        }

        Telefone::travar($whats);
        try {
            $contato = ContatoRepository::buscarPorWhatsapp($whats);
            if ($contato && $contato['excluido_em'] === null) {
                $aberta = OportunidadeRepository::abertaDoContato((int) $contato['id']);
                if ($aberta) {
                    return ['existe' => (int) $aberta['id'], 'visivel' => OportunidadeRepository::buscar((int) $aberta['id']) !== null];
                }
            } else {
                $contato = null; // excluído (LGPD) não é reaproveitado aqui
            }
            $agora = agora_utc();
            $id = Db::transacao(static function () use ($contato, $nome, $whats, $msg, $attr, $linhaId, $funilId, $etapa, $usuarioId, $agora): int {
                $contatoId = $contato ? (int) $contato['id'] : ContatoRepository::criar([
                    'nome' => mb_substr($nome, 0, 150),
                    'whatsapp' => $whats,
                    'whatsapp_variante' => Telefone::variante($whats),
                    'cidade' => null,
                ]);
                $id = OportunidadeRepository::criar([
                    'contato_id' => $contatoId,
                    'funil_id' => $funilId,
                    'etapa_id' => (int) $etapa['id'],
                    'vendedor_id' => VendedorPadrao::paraCriacaoManual($usuarioId),
                    'linha_principal_id' => $linhaId,
                    'origem_id' => self::origemId($attr !== null),
                    'tipo_produto_id' => Db::valor('SELECT tipo_produto_id FROM funis WHERE id = ?', [$funilId]),
                    'primeira_mensagem_em' => $agora,
                    'campanha_id' => $attr['campanha_id'] ?? null,
                    'atribuicao_tipo' => $attr !== null ? 'frase' : 'nenhuma',
                ]);
                AnotacaoRepository::registrarEtapa($id, null, (int) $etapa['id'], $usuarioId);
                if ($msg !== '') {
                    AnotacaoRepository::criar($id, $usuarioId, null, '1ª mensagem do cliente (cadastro rápido): ' . mb_substr($msg, 0, 2000), null, false);
                }
                return $id;
            });
            Auditoria::registrar('oportunidade_criada_rapido', 'oportunidades', $id, ['contato_existente' => (bool) $contato, 'atribuicao' => $attr !== null ? 'frase' : 'nenhuma']);
            $op = Db::linha('SELECT * FROM oportunidades WHERE id = ?', [$id]);
            Eventos::aoMudarEtapa($op, null, EtapaRepository::buscar((int) $etapa['id']));
            return ['id' => $id, 'campanha' => $attr['campanha_nome'] ?? null, 'visivel' => OportunidadeRepository::buscar($id) !== null];
        } finally {
            Telefone::destravar($whats);
        }
    }

    /** Origem "Meta Ads (WhatsApp)" quando a campanha foi reconhecida; "Outro" quando não (mesma regra do WhatsApp). */
    private static function origemId(bool $anuncio): ?int
    {
        $itens = ListaRepository::doTipo('origem', true);
        $alvos = $anuncio ? ['meta ads whatsapp', 'meta ads'] : ['outro'];
        foreach ($alvos as $alvo) {
            foreach ($itens as $i) {
                $n = texto_normalizado((string) $i['valor']);
                if ($n === $alvo || ($alvo === 'meta ads' && str_starts_with($n, 'meta ads'))) {
                    return (int) $i['id'];
                }
            }
        }
        foreach ($itens as $i) {
            if (texto_normalizado((string) $i['valor']) === 'outro') {
                return (int) $i['id'];
            }
        }
        return isset($itens[0]) ? (int) $itens[0]['id'] : null;
    }
}
