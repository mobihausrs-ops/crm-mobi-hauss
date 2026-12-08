-- Etapa 5: Meta Marketing API (só leitura). Fontes em pesquisa_meta_marketing.md (08/12/2026).

-- Status efetivo da Meta e marca de "visto na última sincronização" (objeto que sumiu da conta)
ALTER TABLE meta_campanhas
  ADD COLUMN effective_status VARCHAR(30) NULL AFTER status,
  ADD COLUMN atualizado_meta_em DATETIME NULL AFTER criado_meta_em,
  ADD COLUMN visto_em DATETIME NULL COMMENT 'UTC: última sincronização que devolveu o objeto' AFTER atualizado_meta_em,
  ADD KEY idx_mcamp_status (effective_status);

ALTER TABLE meta_conjuntos
  ADD COLUMN effective_status VARCHAR(30) NULL AFTER status,
  ADD COLUMN visto_em DATETIME NULL AFTER criado_meta_em;

ALTER TABLE meta_anuncios
  ADD COLUMN effective_status VARCHAR(30) NULL AFTER status,
  ADD COLUMN visto_em DATETIME NULL AFTER criado_meta_em;

-- Insights: pais do objeto (agregação e filtro por campanha) e índice para a consulta da tela por período
ALTER TABLE meta_insights_diarios
  ADD COLUMN campanha_id VARCHAR(32) NULL AFTER objeto_id,
  ADD COLUMN conjunto_id VARCHAR(32) NULL AFTER campanha_id,
  ADD KEY idx_minsights_nivel_data (nivel, data, objeto_id),
  ADD KEY idx_minsights_campanha (nivel, campanha_id, data);

-- Leads por campanha no período (tela Campanhas e conferência)
ALTER TABLE oportunidades
  ADD KEY idx_oport_campanha_criado (campanha_id, criado_em);

-- Histórico das sincronizações (Configurações > Anúncios Meta)
CREATE TABLE meta_sync_execucoes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tipo ENUM('estrutura','insights','carga','atribuicao','teste') NOT NULL,
  origem ENUM('cron','botao') NOT NULL DEFAULT 'cron',
  periodo_de DATE NULL,
  periodo_ate DATE NULL,
  ok TINYINT(1) NOT NULL DEFAULT 0,
  resumo VARCHAR(255) NULL,
  erro VARCHAR(500) NULL,
  erro_codigo INT NULL,
  usuario_id INT UNSIGNED NULL,
  iniciado_em DATETIME NOT NULL,
  terminado_em DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_msync_tipo (tipo, iniciado_em),
  CONSTRAINT fk_msync_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Configurações (o token fica só em app/config.php, chave meta_ads.token)
INSERT INTO configuracoes (chave, valor) VALUES
  ('meta_ads_conta_id', 'act_3131376827060493'),
  ('meta_ads_graph_versao', 'v27.0'),
  ('meta_ads_action_conversa', 'onsite_conversion.messaging_conversation_started_7d')
ON DUPLICATE KEY UPDATE valor = valor;
