-- Etapa 6: API de Conversões (Business Messaging, WhatsApp).
-- A tabela eventos_conversao já existe (001). Aqui ela ganha a fila com novas tentativas, os motivos de não envio
-- e o momento do evento (event_time). Pesquisa: crm-etapa6/pesquisa_capi.md.
-- Status: pendente | enviado | falhou | sem_ctwa_clid | expirado | teste | desfeito | desligado
ALTER TABLE eventos_conversao
  MODIFY status VARCHAR(20) NOT NULL DEFAULT 'pendente',
  ADD COLUMN chave VARCHAR(20) NULL AFTER oportunidade_id,
  ADD COLUMN event_time DATETIME NULL AFTER valor,
  ADD COLUMN motivo VARCHAR(255) NULL AFTER status,
  ADD COLUMN proxima_tentativa_em DATETIME NULL AFTER tentativas,
  ADD COLUMN ultima_tentativa_em DATETIME NULL AFTER proxima_tentativa_em,
  ADD COLUMN test_event_code VARCHAR(60) NULL AFTER resposta,
  ADD KEY idx_eventos_fila (status, proxima_tentativa_em),
  ADD KEY idx_eventos_criado (criado_em),
  ADD KEY idx_eventos_chave (chave, status);

-- Mapeamento editável (Configurações > Conversões), versão própria da Graph API, prazo de antiguidade e início da etapa
-- (a varredura do cron não olha oportunidades alteradas antes disso).
INSERT INTO configuracoes (chave, valor) VALUES
  ('conversoes_eventos', '{"lead":{"ativo":1,"nome":"LeadSubmitted"},"qualificado":{"ativo":1,"nome":"QualifiedLead"},"orcamento":{"ativo":1,"nome":"InitiateCheckout"},"venda":{"ativo":1,"nome":"Purchase"},"cancelamento":{"ativo":1,"nome":"OrderCanceled"}}'),
  ('conversoes_graph_versao', 'v27.0'),
  ('conversoes_prazo_dias', '7'),
  ('conversoes_test_event_code', ''),
  ('conversoes_inicio', DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%d %H:%i:%s'))
ON DUPLICATE KEY UPDATE valor = valor;
