-- 013_venda_reaberta.sql
-- Correção da venda fechada (decisão da usuária, 08/12/2026): um cartão em etapa do tipo ganho só vai para a etapa do
-- tipo cancelado; para corrigir um lançamento, o gestor usa "Reabrir venda" na ficha. A reabertura fica na linha do
-- tempo como uma mudança de etapa marcada (evento = 'venda_reaberta') com o resumo do que foi cancelado (pedido,
-- compromissos futuros, tarefa de aviso), sem dado pessoal. Mudanças de etapa comuns deixam as duas colunas vazias.
-- Nenhuma migration antiga foi alterada.
-- Compatível com MySQL 8 e MariaDB 10.6+ (reescrita em 08/12/2026, mesmo resultado final): em vez de
-- ADD COLUMN IF NOT EXISTS (só MariaDB), confere cada coluna em information_schema; se já existe, executa "DO 0".
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE historico_etapas ADD COLUMN evento VARCHAR(30) NULL COMMENT ''Marca da mudança de etapa (ex.: venda_reaberta); vazio nas comuns'' AFTER usuario_id', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'historico_etapas' AND COLUMN_NAME = 'evento');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE historico_etapas ADD COLUMN detalhe VARCHAR(255) NULL COMMENT ''Resumo do que a mudança fez (sem dado pessoal)'' AFTER evento', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'historico_etapas' AND COLUMN_NAME = 'detalhe');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
