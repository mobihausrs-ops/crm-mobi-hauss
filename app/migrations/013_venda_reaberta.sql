-- 013_venda_reaberta.sql
-- Correção da venda fechada (decisão da usuária, 08/12/2026): um cartão em etapa do tipo ganho só vai para a etapa do
-- tipo cancelado; para corrigir um lançamento, o gestor usa "Reabrir venda" na ficha. A reabertura fica na linha do
-- tempo como uma mudança de etapa marcada (evento = 'venda_reaberta') com o resumo do que foi cancelado (pedido,
-- compromissos futuros, tarefa de aviso), sem dado pessoal. Mudanças de etapa comuns deixam as duas colunas vazias.
-- Nenhuma migration antiga foi alterada.
ALTER TABLE historico_etapas
  ADD COLUMN IF NOT EXISTS evento VARCHAR(30) NULL COMMENT 'Marca da mudança de etapa (ex.: venda_reaberta); vazio nas comuns' AFTER usuario_id,
  ADD COLUMN IF NOT EXISTS detalhe VARCHAR(255) NULL COMMENT 'Resumo do que a mudança fez (sem dado pessoal)' AFTER evento;
