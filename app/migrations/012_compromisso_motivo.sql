-- 012_compromisso_motivo.sql
-- Ajuste da Etapa 9 (decisão da usuária): venda desfeita cancela os compromissos futuros ligados ao pedido.
-- O motivo do cancelamento fica numa coluna própria (a observação do compromisso é texto livre da equipe e é
-- regravada ao editar; misturar o motivo nela apagaria ou duplicaria o texto). Cancelamento manual pela agenda
-- deixa o motivo vazio; voltar o compromisso para agendado limpa o motivo.
-- Nenhuma migration antiga foi alterada.
-- Compatível com MySQL 8 e MariaDB 10.6+ (reescrita em 08/12/2026, mesmo resultado final): em vez de
-- ADD COLUMN IF NOT EXISTS (só MariaDB), confere a coluna em information_schema; se já existe, executa "DO 0".
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE compromissos ADD COLUMN status_motivo VARCHAR(255) NULL COMMENT ''Por que o sistema mudou o status (ex.: venda desfeita)'' AFTER status_por', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'compromissos' AND COLUMN_NAME = 'status_motivo');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
