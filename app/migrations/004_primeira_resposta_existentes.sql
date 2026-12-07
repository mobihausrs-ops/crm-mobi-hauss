-- 004_primeira_resposta_existentes.sql
-- Etapa 3: até a Etapa 2 nada gravava primeira_resposta_em. Sem este preenchimento, todos os leads
-- abertos antigos apareceriam como "sem atendimento" ao ligar a Etapa 3.
-- Conta como primeira resposta, nas oportunidades que já existem:
--   1) a primeira anotação registrada depois da criação (a observação digitada na criação não conta);
--   2) a primeira mudança de etapa (saída da etapa em que o lead entrou);
--   3) estar além da 1ª etapa do funil, mesmo sem histórico.
-- Leads parados na 1ª etapa sem nenhuma anotação continuam sem resposta (estão mesmo sem atendimento).

UPDATE oportunidades o
SET o.primeira_resposta_em = NULLIF(LEAST(
  COALESCE((SELECT MIN(a.criado_em) FROM anotacoes a
            WHERE a.oportunidade_id = o.id AND a.criado_em > DATE_ADD(o.criado_em, INTERVAL 5 SECOND)), '9999-12-31 00:00:00'),
  COALESCE((SELECT MIN(h.criado_em) FROM historico_etapas h
            WHERE h.oportunidade_id = o.id AND h.etapa_de IS NOT NULL), '9999-12-31 00:00:00')
), '9999-12-31 00:00:00')
WHERE o.primeira_resposta_em IS NULL;

-- 3) Oportunidades que já estão além da 1ª etapa do funil sem histórico (ex.: importadas): contam como atendidas
--    desde a última mudança de etapa (ou a criação).
UPDATE oportunidades o
JOIN etapas e ON e.id = o.etapa_id
JOIN (SELECT funil_id, MIN(ordem) AS primeira FROM etapas GROUP BY funil_id) p ON p.funil_id = e.funil_id
SET o.primeira_resposta_em = COALESCE(o.etapa_alterada_em, o.criado_em)
WHERE o.primeira_resposta_em IS NULL AND e.ordem > p.primeira;
