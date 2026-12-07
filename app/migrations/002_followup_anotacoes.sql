-- 002_followup_anotacoes.sql
-- Etapa 2: campo "próximo follow-up" das anotações (a Etapa 3 transforma em tarefa).

ALTER TABLE anotacoes
  ADD COLUMN proximo_followup_em DATETIME NULL AFTER texto,
  ADD KEY idx_anot_followup (proximo_followup_em);
