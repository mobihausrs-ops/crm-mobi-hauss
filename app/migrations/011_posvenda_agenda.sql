-- 011_posvenda_agenda.sql
-- Etapa 9: agenda, pedidos, assistência técnica, pós-montagem e troca de vendedor.
-- As tabelas compromissos, pedidos e assistencias já existem desde a 001; aqui entram só as colunas que faltam
-- (conferidas contra a 001 em 08/12/2026), o histórico de troca de responsável e a configuração do link do Google.
-- Nenhuma migration antiga foi alterada.
-- Compatível com MySQL 8 e MariaDB 10.6+ (reescrita em 08/12/2026, mesmo resultado final): sem sintaxe exclusiva do
-- MariaDB (nada de ADD COLUMN IF NOT EXISTS). Cada coluna, índice e chave estrangeira é conferido antes em
-- information_schema; se já existe, o bloco executa "DO 0" (não faz nada). Pode rodar de novo sem erro.
-- Sem DELIMITER nem procedure: o Migrador divide o arquivo por ";" e executa um comando por vez na mesma conexão.

-- Agenda: de onde veio o compromisso (pedido ou assistência), quem criou e quando o status mudou
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE compromissos ADD COLUMN pedido_id INT UNSIGNED NULL AFTER oportunidade_id', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'compromissos' AND COLUMN_NAME = 'pedido_id');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE compromissos ADD COLUMN assistencia_id INT UNSIGNED NULL AFTER pedido_id', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'compromissos' AND COLUMN_NAME = 'assistencia_id');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE compromissos ADD COLUMN criado_por INT UNSIGNED NULL AFTER observacao', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'compromissos' AND COLUMN_NAME = 'criado_por');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE compromissos ADD COLUMN status_em DATETIME NULL COMMENT ''UTC: quando virou realizado, nao_compareceu ou cancelado'' AFTER status', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'compromissos' AND COLUMN_NAME = 'status_em');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE compromissos ADD COLUMN status_por INT UNSIGNED NULL AFTER status_em', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'compromissos' AND COLUMN_NAME = 'status_por');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE compromissos ADD KEY idx_comp_status_inicio (status, inicio)', 'DO 0') FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'compromissos' AND INDEX_NAME = 'idx_comp_status_inicio');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE compromissos ADD KEY idx_comp_pedido (pedido_id)', 'DO 0') FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'compromissos' AND INDEX_NAME = 'idx_comp_pedido');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE compromissos ADD KEY idx_comp_assistencia (assistencia_id)', 'DO 0') FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'compromissos' AND INDEX_NAME = 'idx_comp_assistencia');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE compromissos ADD CONSTRAINT fk_comp_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos (id) ON DELETE SET NULL', 'DO 0') FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'compromissos' AND CONSTRAINT_NAME = 'fk_comp_pedido' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE compromissos ADD CONSTRAINT fk_comp_assistencia FOREIGN KEY (assistencia_id) REFERENCES assistencias (id) ON DELETE SET NULL', 'DO 0') FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'compromissos' AND CONSTRAINT_NAME = 'fk_comp_assistencia' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE compromissos ADD CONSTRAINT fk_comp_criado_por FOREIGN KEY (criado_por) REFERENCES usuarios (id) ON DELETE SET NULL', 'DO 0') FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'compromissos' AND CONSTRAINT_NAME = 'fk_comp_criado_por' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE compromissos ADD CONSTRAINT fk_comp_status_por FOREIGN KEY (status_por) REFERENCES usuarios (id) ON DELETE SET NULL', 'DO 0') FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'compromissos' AND CONSTRAINT_NAME = 'fk_comp_status_por' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Pedidos: um por oportunidade (criado pela venda), cancelamento junto com a venda e os registros da pós-montagem.
-- A chave única falha se já houver dois pedidos da mesma oportunidade (conferir antes, em banco com dados).
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pedidos ADD UNIQUE KEY uq_pedidos_oportunidade (oportunidade_id)', 'DO 0') FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND INDEX_NAME = 'uq_pedidos_oportunidade');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pedidos ADD COLUMN cancelado_em DATETIME NULL COMMENT ''UTC: a venda foi desfeita ou cancelada'' AFTER status', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND COLUMN_NAME = 'cancelado_em');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pedidos ADD COLUMN montado_em DATETIME NULL COMMENT ''UTC: primeira vez que chegou a Montado'' AFTER data_montagem', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND COLUMN_NAME = 'montado_em');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pedidos ADD COLUMN nps_em DATETIME NULL AFTER nps', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND COLUMN_NAME = 'nps_em');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pedidos ADD COLUMN avaliacao_pedida_em DATETIME NULL AFTER avaliacao_google_pedida', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND COLUMN_NAME = 'avaliacao_pedida_em');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pedidos ADD COLUMN avaliacao_google_recebida TINYINT(1) NOT NULL DEFAULT 0 AFTER avaliacao_pedida_em', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND COLUMN_NAME = 'avaliacao_google_recebida');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pedidos ADD COLUMN avaliacao_recebida_em DATETIME NULL AFTER avaliacao_google_recebida', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND COLUMN_NAME = 'avaliacao_recebida_em');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pedidos ADD COLUMN foto_ambiente_pedida TINYINT(1) NOT NULL DEFAULT 0 AFTER avaliacao_recebida_em', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND COLUMN_NAME = 'foto_ambiente_pedida');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pedidos ADD COLUMN foto_recebida_em DATETIME NULL AFTER foto_ambiente_recebida', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND COLUMN_NAME = 'foto_recebida_em');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pedidos ADD COLUMN observacao TEXT NULL AFTER foto_recebida_em', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND COLUMN_NAME = 'observacao');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pedidos ADD KEY idx_pedidos_entrega (data_entrega)', 'DO 0') FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND INDEX_NAME = 'idx_pedidos_entrega');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pedidos ADD KEY idx_pedidos_nps_em (nps_em)', 'DO 0') FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND INDEX_NAME = 'idx_pedidos_nps_em');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Assistência técnica: tipo (peça faltando, ajuste, avaria, outro), o que foi feito e quem abriu/resolveu
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE assistencias ADD COLUMN tipo VARCHAR(20) NOT NULL DEFAULT ''outro'' AFTER pedido_id', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assistencias' AND COLUMN_NAME = 'tipo');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE assistencias ADD COLUMN resolucao TEXT NULL AFTER resolvida_em', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assistencias' AND COLUMN_NAME = 'resolucao');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE assistencias ADD COLUMN aberta_por INT UNSIGNED NULL AFTER resolucao', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assistencias' AND COLUMN_NAME = 'aberta_por');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE assistencias ADD COLUMN resolvida_por INT UNSIGNED NULL AFTER aberta_por', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assistencias' AND COLUMN_NAME = 'resolvida_por');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE assistencias ADD KEY idx_assist_resolvida (resolvida_em)', 'DO 0') FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assistencias' AND INDEX_NAME = 'idx_assist_resolvida');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE assistencias ADD CONSTRAINT fk_assist_aberta_por FOREIGN KEY (aberta_por) REFERENCES usuarios (id) ON DELETE SET NULL', 'DO 0') FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'assistencias' AND CONSTRAINT_NAME = 'fk_assist_aberta_por' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE assistencias ADD CONSTRAINT fk_assist_resolvida_por FOREIGN KEY (resolvida_por) REFERENCES usuarios (id) ON DELETE SET NULL', 'DO 0') FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'assistencias' AND CONSTRAINT_NAME = 'fk_assist_resolvida_por' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Troca de responsável (vendedor) do lead: aparece na linha do tempo da oportunidade (a auditoria grava também)
CREATE TABLE IF NOT EXISTS historico_responsavel (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oportunidade_id INT UNSIGNED NOT NULL,
  vendedor_de INT UNSIGNED NULL,
  vendedor_para INT UNSIGNED NULL,
  usuario_id INT UNSIGNED NULL COMMENT 'quem fez a troca',
  tarefas_movidas INT UNSIGNED NOT NULL DEFAULT 0,
  compromissos_movidos INT UNSIGNED NOT NULL DEFAULT 0,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_hresp_oport (oportunidade_id, criado_em),
  CONSTRAINT fk_hresp_oport FOREIGN KEY (oportunidade_id) REFERENCES oportunidades (id) ON DELETE CASCADE,
  CONSTRAINT fk_hresp_de FOREIGN KEY (vendedor_de) REFERENCES usuarios (id) ON DELETE SET NULL,
  CONSTRAINT fk_hresp_para FOREIGN KEY (vendedor_para) REFERENCES usuarios (id) ON DELETE SET NULL,
  CONSTRAINT fk_hresp_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Link de avaliação do Google (vazio até o gestor preencher em Configurações > Pós-venda).
-- posvenda_inicio: só vendas fechadas a partir daqui ganham pedido automático (as antigas seguem a recompra da Etapa 3).
INSERT INTO configuracoes (chave, valor) VALUES
  ('posvenda_link_google', ''),
  ('posvenda_inicio', DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%d %H:%i:%s'))
ON DUPLICATE KEY UPDATE valor = valor;
