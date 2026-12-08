<?php
// Anotações por tipo (Nota, Ligação, WhatsApp, Visita, Medição, E-mail) e histórico de etapas.
declare(strict_types=1);

final class AnotacaoRepository
{
    public static function criar(int $oportunidadeId, ?int $usuarioId, ?int $tipoId, string $texto, ?string $followupUtc, bool $contaComoResposta = true): int
    {
        Db::q(
            'INSERT INTO anotacoes (oportunidade_id, usuario_id, tipo_id, texto, proximo_followup_em, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$oportunidadeId, $usuarioId, $tipoId, $texto, $followupUtc, agora_utc(), agora_utc()]
        );
        $id = Db::ultimoId();
        // Lead sem conversa no WhatsApp: uma anotação registrada conta como resposta (regra da Etapa 3, decisão da usuária).
        // Lead com conversa: só a resposta na conversa conta (Etapa 4). A observação da criação nunca conta.
        if ($contaComoResposta) {
            Db::q('UPDATE oportunidades SET ultimo_contato_em = ? WHERE id = ?', [agora_utc(), $oportunidadeId]);
            Db::q(
                "UPDATE oportunidades o SET o.primeira_resposta_origem = IF(o.primeira_resposta_em IS NULL, 'anotacao', o.primeira_resposta_origem),
                        o.primeira_resposta_em = COALESCE(o.primeira_resposta_em, ?)
                 WHERE o.id = ? AND NOT EXISTS (SELECT 1 FROM conversas cv WHERE cv.oportunidade_id = o.id)",
                [agora_utc(), $oportunidadeId]
            );
            PainelAtendimento::completarUm($oportunidadeId); // Etapa 7: minutos de expediente até a 1ª resposta
        }
        return $id;
    }

    /**
     * Linha do tempo: anotações + mudanças de etapa + trocas de responsável (Etapa 9), em ordem cronológica.
     * Nas mudanças de etapa, "tipo" traz a marca (evento, ex.: venda_reaberta) e "texto" o resumo (detalhe), migration 013.
     */
    public static function linhaDoTempo(int $oportunidadeId): array
    {
        return Db::todas(
            "SELECT 'anotacao' AS item, a.id, a.criado_em, a.texto, a.proximo_followup_em, l.valor AS tipo, u.nome AS autor,
                    NULL AS etapa_de, NULL AS etapa_para
             FROM anotacoes a LEFT JOIN listas l ON l.id = a.tipo_id LEFT JOIN usuarios u ON u.id = a.usuario_id
             WHERE a.oportunidade_id = ?
             UNION ALL
             SELECT 'etapa' AS item, h.id, h.criado_em, h.detalhe, NULL, h.evento, u.nome, ed.nome, ep.nome
             FROM historico_etapas h LEFT JOIN usuarios u ON u.id = h.usuario_id
             LEFT JOIN etapas ed ON ed.id = h.etapa_de JOIN etapas ep ON ep.id = h.etapa_para
             WHERE h.oportunidade_id = ?
             UNION ALL
             SELECT 'responsavel' AS item, r.id, r.criado_em, CONCAT(r.tarefas_movidas, ':', r.compromissos_movidos), NULL, NULL, u.nome, ud.nome, up.nome
             FROM historico_responsavel r LEFT JOIN usuarios u ON u.id = r.usuario_id
             LEFT JOIN usuarios ud ON ud.id = r.vendedor_de LEFT JOIN usuarios up ON up.id = r.vendedor_para
             WHERE r.oportunidade_id = ?
             ORDER BY criado_em, item DESC, id",
            [$oportunidadeId, $oportunidadeId, $oportunidadeId]
        );
    }

    /** $evento/$detalhe (migration 013): marca e resumo da mudança (ex.: venda reaberta); vazios nas mudanças comuns. */
    public static function registrarEtapa(int $oportunidadeId, ?int $de, int $para, ?int $usuarioId, ?string $evento = null, ?string $detalhe = null): void
    {
        Db::q(
            'INSERT INTO historico_etapas (oportunidade_id, etapa_de, etapa_para, usuario_id, evento, detalhe, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$oportunidadeId, $de, $para, $usuarioId, $evento, $detalhe !== null ? mb_substr($detalhe, 0, 255) : null, agora_utc()]
        );
    }
}
