-- 011_posvenda_agenda.sql
-- Etapa 9: agenda, pedidos, assistência técnica, pós-montagem e troca de vendedor.
-- As tabelas compromissos, pedidos e assistencias já existem desde a 001; aqui entram só as colunas que faltam
-- (conferidas contra a 001 em 08/12/2026), o histórico de troca de responsável e a configuração do link do Google.
-- Nenhuma migration antiga foi alterada.

-- Agenda: de onde veio o compromisso (pedido ou assistência), quem criou e quando o status mudou
ALTER TABLE compromissos
  ADD COLUMN pedido_id INT UNSIGNED NULL AFTER oportunidade_id,
  ADD COLUMN assistencia_id INT UNSIGNED NULL AFTER pedido_id,
  ADD COLUMN criado_por INT UNSIGNED NULL AFTER observacao,
  ADD COLUMN status_em DATETIME NULL COMMENT 'UTC: quando virou realizado, nao_compareceu ou cancelado' AFTER status,
  ADD COLUMN status_por INT UNSIGNED NULL AFTER status_em,
  ADD KEY idx_comp_status_inicio (status, inicio),
  ADD KEY idx_comp_pedido (pedido_id),
  ADD KEY idx_comp_assistencia (assistencia_id),
  ADD CONSTRAINT fk_comp_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos (id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_comp_assistencia FOREIGN KEY (assistencia_id) REFERENCES assistencias (id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_comp_criado_por FOREIGN KEY (criado_por) REFERENCES usuarios (id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_comp_status_por FOREIGN KEY (status_por) REFERENCES usuarios (id) ON DELETE SET NULL;

-- Pedidos: um por oportunidade (criado pela venda), cancelamento junto com a venda e os registros da pós-montagem
ALTER TABLE pedidos
  ADD UNIQUE KEY uq_pedidos_oportunidade (oportunidade_id),
  ADD COLUMN cancelado_em DATETIME NULL COMMENT 'UTC: a venda foi desfeita ou cancelada' AFTER status,
  ADD COLUMN montado_em DATETIME NULL COMMENT 'UTC: primeira vez que chegou a Montado' AFTER data_montagem,
  ADD COLUMN nps_em DATETIME NULL AFTER nps,
  ADD COLUMN avaliacao_pedida_em DATETIME NULL AFTER avaliacao_google_pedida,
  ADD COLUMN avaliacao_google_recebida TINYINT(1) NOT NULL DEFAULT 0 AFTER avaliacao_pedida_em,
  ADD COLUMN avaliacao_recebida_em DATETIME NULL AFTER avaliacao_google_recebida,
  ADD COLUMN foto_ambiente_pedida TINYINT(1) NOT NULL DEFAULT 0 AFTER avaliacao_recebida_em,
  ADD COLUMN foto_recebida_em DATETIME NULL AFTER foto_ambiente_recebida,
  ADD COLUMN observacao TEXT NULL AFTER foto_recebida_em,
  ADD KEY idx_pedidos_entrega (data_entrega),
  ADD KEY idx_pedidos_nps_em (nps_em);

-- Assistência técnica: tipo (peça faltando, ajuste, avaria, outro), o que foi feito e quem abriu/resolveu
ALTER TABLE assistencias
  ADD COLUMN tipo VARCHAR(20) NOT NULL DEFAULT 'outro' AFTER pedido_id,
  ADD COLUMN resolucao TEXT NULL AFTER resolvida_em,
  ADD COLUMN aberta_por INT UNSIGNED NULL AFTER resolucao,
  ADD COLUMN resolvida_por INT UNSIGNED NULL AFTER aberta_por,
  ADD KEY idx_assist_resolvida (resolvida_em),
  ADD CONSTRAINT fk_assist_aberta_por FOREIGN KEY (aberta_por) REFERENCES usuarios (id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_assist_resolvida_por FOREIGN KEY (resolvida_por) REFERENCES usuarios (id) ON DELETE SET NULL;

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
