-- Etapa 4 (correções da revisão e dos testes): marcações da conversa e configurações novas.

-- Regra B: conversa nascida de mensagem da loja pelo celular (eco) e marcação "Não é lead"
-- (sem oportunidade automática enquanto estiver marcada; pode ser desfeita).
ALTER TABLE conversas
  ADD COLUMN iniciada_pela_loja TINYINT(1) NOT NULL DEFAULT 0 AFTER status,
  ADD COLUMN nao_lead_em DATETIME NULL AFTER iniciada_pela_loja,
  ADD COLUMN nao_lead_por INT UNSIGNED NULL AFTER nao_lead_em,
  ADD CONSTRAINT fk_conv_nao_lead_por FOREIGN KEY (nao_lead_por) REFERENCES usuarios (id) ON DELETE SET NULL;

-- Mensagem presa em "enviando" (o cron marca como falhou depois de 10 min)
ALTER TABLE mensagens
  ADD KEY idx_msg_status_criado (status, criado_em);

-- Regra A: histórico só de quem já é contato ('1'); contador das conversas ignoradas
INSERT INTO configuracoes (chave, valor) VALUES
  ('whatsapp_historico_so_contatos', '1'),
  ('whatsapp_historico_ignoradas', '0')
ON DUPLICATE KEY UPDATE valor = valor;
