-- 019_perfil_comercial.sql
-- Perfil "comercial" (16/12/2026, decisão da usuária): mesmo escopo do vendedor (só os próprios leads, conversas,
-- tarefas, agenda, pedidos e instalação), sem Financeiro, Painel financeiro e Comissões. O valor entra NO FIM do ENUM
-- de usuarios.perfil (gestor, vendedor e montador continuam iguais; acrescentar no fim não reescreve os dados).
-- Compatível com MySQL 8 e MariaDB 10.6+ (modelo da 017). Pode rodar de novo sem erro.

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

SET @sql = (SELECT IF(COUNT(*) = 1, 'ALTER TABLE usuarios MODIFY COLUMN perfil ENUM(''gestor'',''vendedor'',''montador'',''comercial'') NOT NULL DEFAULT ''vendedor''', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'perfil' AND COLUMN_TYPE NOT LIKE '%comercial%');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
