-- 018: remove o índice idx_pedidos_oport, redundante com a chave única uq_pedidos_oportunidade (ressalva 13 da Etapa 9).
-- Só remove; nada é apagado de dados. Pode rodar duas vezes (confere antes em information_schema).
SET NAMES utf8mb4;

SET @sql = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE pedidos DROP INDEX idx_pedidos_oport', 'DO 0') FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND INDEX_NAME = 'idx_pedidos_oport'
    AND EXISTS (SELECT 1 FROM information_schema.STATISTICS s2 WHERE s2.TABLE_SCHEMA = DATABASE() AND s2.TABLE_NAME = 'pedidos'
                AND s2.INDEX_NAME = 'uq_pedidos_oportunidade'));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
