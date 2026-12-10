<?php
// Lote 1 (v1.1.0), itens 1.3 e 1.5: conferência diária do gestor e indicador "lead → visita" por campanha.
// 1.3: no dia escolhido (padrão: ontem, no fuso da loja), conversas iniciadas na Meta (insights por anúncio) ×
//      leads criados no CRM com campanha, por campanha; diferença acima de 20% fica em destaque. Lista dos leads
//      do dia sem origem (sem campanha/anúncio e origem vazia ou "Outro").
// 1.5: leads criados no período, por campanha, e quantos passaram pela etapa marcada como visita (marca_visita).
// Leads de teste e excluídos ficam fora. Só leitura.
declare(strict_types=1);

final class ConferenciaLeads
{
    public const LIMITE_PCT = 20.0;

    public static function dia(string $dia): array
    {
        [$ini, $fim] = Periodo::intervaloUtc($dia, $dia);
        $meta = [];
        foreach (Db::todas(
            "SELECT COALESCE(an.campanha_id, i.campanha_id) AS camp, SUM(i.conversas_iniciadas) AS n
             FROM meta_insights_diarios i LEFT JOIN meta_anuncios an ON an.id = i.objeto_id
             WHERE i.nivel = 'anuncio' AND i.data = ? GROUP BY camp",
            [$dia]
        ) as $l) {
            $meta[(string) $l['camp']] = (int) $l['n'];
        }
        $crm = [];
        foreach (Db::todas(
            "SELECT COALESCE(o.campanha_id, an.campanha_id) AS camp, COUNT(*) AS n
             FROM oportunidades o LEFT JOIN meta_anuncios an ON an.id = o.anuncio_id
             WHERE o.criado_em >= ? AND o.criado_em < ? AND o.excluido_em IS NULL AND o.is_teste = 0
               AND (o.campanha_id IS NOT NULL OR o.anuncio_id IS NOT NULL)
             GROUP BY camp",
            [$ini, $fim]
        ) as $l) {
            $crm[(string) $l['camp']] = (int) $l['n'];
        }
        $ids = array_unique(array_merge(array_keys($meta), array_keys($crm)));
        $nomes = self::nomesCampanhas($ids);
        $linhas = [];
        foreach ($ids as $id) {
            $m = $meta[$id] ?? 0;
            $c = $crm[$id] ?? 0;
            $linhas[] = ['id' => $id, 'nome' => $id === '' ? 'Anúncio sem campanha identificada' : ($nomes[$id] ?? 'Campanha ' . $id),
                'conversas' => $m, 'leads' => $c] + self::diferenca($m, $c);
        }
        usort($linhas, static fn($a, $b) => [$b['destaque'], $b['conversas'] + $b['leads']] <=> [$a['destaque'], $a['conversas'] + $a['leads']]);
        $totM = array_sum($meta);
        $totC = array_sum($crm);
        return [
            'linhas' => $linhas,
            'total' => ['conversas' => $totM, 'leads' => $totC] + self::diferenca($totM, $totC),
            'semOrigem' => self::semOrigem($ini, $fim),
        ];
    }

    /** Diferença do CRM em relação à Meta; destaque acima de 20% (ou leads sem conversa registrada na Meta). */
    public static function diferenca(int $meta, int $crm): array
    {
        if ($meta === 0) {
            return ['pct' => null, 'destaque' => $crm > 0];
        }
        $pct = round(($crm - $meta) / $meta * 100, 1);
        return ['pct' => $pct, 'destaque' => abs($pct) > self::LIMITE_PCT];
    }

    /** Leads do intervalo sem campanha, sem anúncio e com origem vazia ou "Outro". */
    public static function semOrigem(string $ini, string $fim): array
    {
        $outro = array_map(static fn($i) => (int) $i['id'], array_filter(ListaRepository::doTipo('origem'), static fn($i) => texto_normalizado((string) $i['valor']) === 'outro'));
        $cond = 'o.origem_id IS NULL' . ($outro ? ' OR o.origem_id IN (' . implode(',', $outro) . ')' : '');
        return Db::todas(
            "SELECT o.id, o.criado_em, c.nome, u.nome AS vendedor, l.valor AS origem
             FROM oportunidades o JOIN contatos c ON c.id = o.contato_id
             LEFT JOIN usuarios u ON u.id = o.vendedor_id LEFT JOIN listas l ON l.id = o.origem_id
             WHERE o.criado_em >= ? AND o.criado_em < ? AND o.excluido_em IS NULL AND o.is_teste = 0
               AND o.campanha_id IS NULL AND o.anuncio_id IS NULL AND ($cond)
             ORDER BY o.criado_em LIMIT 200",
            [$ini, $fim]
        );
    }

    /** 1.5: leads do período por campanha e quantos passaram pela etapa de visita ao showroom. */
    public static function visitas(string $de, string $ate): array
    {
        [$ini, $fim] = Periodo::intervaloUtc($de, $ate);
        $linhas = Db::todas(
            "SELECT COALESCE(o.campanha_id, an.campanha_id, '') AS camp, COUNT(*) AS leads,
                    SUM(EXISTS (SELECT 1 FROM historico_etapas h JOIN etapas ev ON ev.id = h.etapa_para
                                WHERE h.oportunidade_id = o.id AND ev.marca_visita = 1)) AS visitas
             FROM oportunidades o LEFT JOIN meta_anuncios an ON an.id = o.anuncio_id
             WHERE o.criado_em >= ? AND o.criado_em < ? AND o.excluido_em IS NULL AND o.is_teste = 0
             GROUP BY camp ORDER BY leads DESC LIMIT 200",
            [$ini, $fim]
        );
        $nomes = self::nomesCampanhas(array_column($linhas, 'camp'));
        $r = [];
        foreach ($linhas as $l) {
            $id = (string) $l['camp'];
            $leads = (int) $l['leads'];
            $vis = (int) $l['visitas'];
            $r[] = ['id' => $id, 'nome' => $id === '' ? 'Sem campanha (orgânico, indicação, loja...)' : ($nomes[$id] ?? 'Campanha ' . $id),
                'leads' => $leads, 'visitas' => $vis, 'taxa' => $leads > 0 ? round($vis / $leads * 100, 1) : null];
        }
        return $r;
    }

    public static function temEtapaVisita(): bool
    {
        return (bool) Db::valor('SELECT 1 FROM etapas WHERE marca_visita = 1 AND ativa = 1 LIMIT 1');
    }

    private static function nomesCampanhas(array $ids): array
    {
        $ids = array_values(array_filter(array_map('strval', $ids), static fn($i) => $i !== ''));
        if (!$ids) {
            return [];
        }
        $r = [];
        foreach (Db::todas('SELECT id, nome FROM meta_campanhas WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $c) {
            $r[(string) $c['id']] = (string) $c['nome'];
        }
        return $r;
    }
}
