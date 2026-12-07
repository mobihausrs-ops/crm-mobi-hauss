-- Etapa 3: tarefas, follow-ups, automações e notificações.

-- Tarefas: tipo padronizado, descrição, cancelamento e chave de idempotência das automações
ALTER TABLE tarefas
  ADD COLUMN descricao TEXT NULL AFTER titulo,
  ADD COLUMN cancelada_em DATETIME NULL AFTER concluida_em,
  ADD COLUMN automacao VARCHAR(30) NULL AFTER origem,
  ADD COLUMN chave_automacao VARCHAR(120) NULL AFTER automacao,
  ADD COLUMN anotacao_id INT UNSIGNED NULL AFTER chave_automacao,
  ADD COLUMN criado_por INT UNSIGNED NULL AFTER anotacao_id,
  ADD UNIQUE KEY uq_tarefas_chave (chave_automacao),
  ADD KEY idx_tarefas_pendentes (concluida_em, cancelada_em, vence_em),
  ADD CONSTRAINT fk_tarefas_anotacao FOREIGN KEY (anotacao_id) REFERENCES anotacoes (id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_tarefas_criado_por FOREIGN KEY (criado_por) REFERENCES usuarios (id) ON DELETE SET NULL;

UPDATE tarefas SET tipo = 'outro' WHERE tipo NOT IN ('follow_up','ligacao','visita','medicao','envio_projeto','outro');

-- Oportunidade parada: prazo por etapa (NULL = usa o padrão da automação)
ALTER TABLE etapas ADD COLUMN dias_parada SMALLINT UNSIGNED NULL AFTER marca_qualificado;

-- Notificações internas (sino do cabeçalho)
CREATE TABLE notificacoes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(40) NOT NULL,
  texto VARCHAR(255) NOT NULL,
  link VARCHAR(255) NULL,
  chave VARCHAR(150) NULL,
  oportunidade_id INT UNSIGNED NULL,
  lida_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_notif_chave (chave),
  KEY idx_notif_usuario (usuario_id, lida_em, criado_em),
  KEY idx_notif_oport (oportunidade_id),
  CONSTRAINT fk_notif_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
  CONSTRAINT fk_notif_oport FOREIGN KEY (oportunidade_id) REFERENCES oportunidades (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Regras das automações (cada uma com liga/desliga e prazos editáveis em Configurações > Automações)
INSERT INTO configuracoes (chave, valor) VALUES
  ('automacoes', '{"orcamento":{"ativo":true,"dias":[1,3,7,15]},"atendimento":{"ativo":true,"escalonar_min":30},"proposta_vencendo":{"ativo":true,"dias":2},"parada":{"ativo":true,"dias":5},"prazo_imovel":{"ativo":true,"dias":30},"recompra":{"ativo":true,"dias":180},"resumo_diario":{"ativo":true,"hora":"07:30"}}')
ON DUPLICATE KEY UPDATE valor = valor;
