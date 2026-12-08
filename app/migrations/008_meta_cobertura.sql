-- Etapa 5 (correções): cobertura dos insights por dia, para recuperar e avisar dias sem dados da Meta.
-- Um dia entra aqui quando uma leitura de insights que o inclui termina com sucesso (mesmo sem gasto no dia).
CREATE TABLE IF NOT EXISTS meta_insights_dias (
  data DATE NOT NULL,
  lido_em DATETIME NOT NULL,
  PRIMARY KEY (data)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dias já lidos antes desta migration: os períodos das sincronizações de insights e da carga que terminaram bem
INSERT IGNORE INTO meta_insights_dias (data, lido_em)
SELECT DATE_ADD(e.periodo_de, INTERVAL s.n DAY), MAX(COALESCE(e.terminado_em, e.iniciado_em))
FROM meta_sync_execucoes e
JOIN (SELECT a.i + b.i * 10 + c.i * 100 AS n
      FROM (SELECT 0 AS i UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) a
      CROSS JOIN (SELECT 0 AS i UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) b
      CROSS JOIN (SELECT 0 AS i UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3) c) s
  ON s.n <= DATEDIFF(e.periodo_ate, e.periodo_de)
WHERE e.ok = 1 AND e.tipo IN ('insights', 'carga') AND e.periodo_de IS NOT NULL AND e.periodo_ate IS NOT NULL
GROUP BY DATE_ADD(e.periodo_de, INTERVAL s.n DAY);

-- Último dia lido com sucesso pela rotina diária (ponto de partida da recuperação automática)
INSERT IGNORE INTO configuracoes (chave, valor)
SELECT 'meta_ads_insights_ok_ate', c.valor FROM configuracoes c WHERE c.chave = 'meta_ads_insights_dia' AND c.valor IS NOT NULL AND c.valor <> '';
