-- Etapa 4: WhatsApp Cloud API com Coexistência (webhook, conversas, mídia, métricas).
-- Campos da Meta conforme a pesquisa de 07/12/2026 (pesquisa_meta_whatsapp.md).

-- Contato: BSUID (contacts[].user_id, formato "BR.xxxxx"). O contato pode vir sem wa_id.
ALTER TABLE contatos
  ADD COLUMN wa_user_id VARCHAR(100) NULL AFTER whatsapp_variante,
  ADD KEY idx_contatos_wa_user (wa_user_id);

-- Conversa: wa_id pode faltar (usuário só com BSUID); janela de entrada gratuita (anúncio, 7 dias);
-- "aguardando_desde" = 1ª mensagem do cliente ainda sem resposta (base do alerta, uma chave por mensagem).
ALTER TABLE conversas
  MODIFY wa_id VARCHAR(20) NULL,
  ADD COLUMN wa_user_id VARCHAR(100) NULL AFTER wa_id,
  ADD COLUMN aguardando_desde DATETIME NULL AFTER ultima_msg_de,
  ADD COLUMN referral_em DATETIME NULL COMMENT 'Mensagem do cliente vinda de anúncio (abre a chance da janela gratuita)' AFTER janela_tipo,
  ADD COLUMN janela_entrada_expira_em DATETIME NULL COMMENT 'Janela de entrada gratuita (anúncio): 7 dias' AFTER referral_em,
  ADD COLUMN ultima_saida_em DATETIME NULL AFTER aguardando_desde,
  ADD COLUMN followups_sem_resposta SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER ultima_saida_em,
  ADD COLUMN previa VARCHAR(160) NULL AFTER followups_sem_resposta,
  ADD KEY idx_conv_wa_user (wa_user_id),
  ADD KEY idx_conv_aguardando (aguardando_desde),
  ADD KEY idx_conv_ultima (ultima_msg_em);

-- Mensagens: todos os status (com "reproduzida" e "enviando"), erro com código, preço por mensagem,
-- mídia (status do download, tamanho, nome), resposta a outra mensagem, edição e exclusão pelo celular, histórico.
ALTER TABLE mensagens
  MODIFY origem ENUM('crm','celular','template','sistema','cliente') NOT NULL DEFAULT 'crm',
  MODIFY status ENUM('recebida','enviando','enviada','entregue','lida','reproduzida','falhou') NOT NULL DEFAULT 'recebida',
  ADD COLUMN contexto_wamid VARCHAR(191) NULL AFTER wamid,
  ADD COLUMN erro_codigo INT NULL AFTER erro,
  ADD COLUMN pricing_tipo VARCHAR(40) NULL AFTER categoria_cobranca,
  ADD COLUMN midia_status ENUM('pendente','baixada','falhou','expirada','apagada') NULL AFTER midia_mime,
  ADD COLUMN midia_tamanho INT UNSIGNED NULL AFTER midia_status,
  ADD COLUMN midia_nome VARCHAR(255) NULL AFTER midia_tamanho,
  ADD COLUMN midia_sha256 VARCHAR(100) NULL AFTER midia_nome,
  ADD COLUMN midia_tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER midia_sha256,
  ADD COLUMN historico TINYINT(1) NOT NULL DEFAULT 0 AFTER usuario_id,
  ADD COLUMN editada_em DATETIME NULL AFTER enviada_em,
  ADD COLUMN apagada_em DATETIME NULL AFTER editada_em,
  ADD KEY idx_msg_conversa_atual (conversa_id, atualizado_em),
  ADD KEY idx_msg_conversa_enviada (conversa_id, enviada_em),
  ADD KEY idx_msg_midia (midia_status),
  ADD KEY idx_msg_cota (direcao, origem, criado_em),
  ADD KEY idx_msg_pricing (pricing_tipo, criado_em);

-- Status recebidos por webhook: idempotência por (wamid, status). Guarda também o status de mensagem
-- que ainda não existe aqui (o eco do celular pode chegar depois do status).
CREATE TABLE mensagem_status (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  wamid VARCHAR(191) NOT NULL,
  status VARCHAR(20) NOT NULL,
  ocorrido_em DATETIME NULL,
  erro_codigo INT NULL,
  erro VARCHAR(255) NULL,
  pricing_tipo VARCHAR(40) NULL,
  pricing_categoria VARCHAR(40) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_msgstatus (wamid, status),
  KEY idx_msgstatus_criado (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Referral (Click-to-WhatsApp): campos da pesquisa que faltavam
ALTER TABLE referrals
  ADD COLUMN image_url VARCHAR(1000) NULL AFTER media_type,
  ADD COLUMN video_url VARCHAR(1000) NULL AFTER image_url,
  ADD COLUMN thumbnail_url VARCHAR(1000) NULL AFTER video_url,
  ADD COLUMN welcome_message TEXT NULL AFTER thumbnail_url;

-- Fila do webhook: tentativas, trava de processamento e erro definitivo (processado = 2)
ALTER TABLE webhook_log
  ADD COLUMN tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER processado,
  ADD COLUMN processando_desde DATETIME NULL AFTER tentativas,
  ADD COLUMN processado_em DATETIME NULL AFTER processando_desde;

-- Métricas de atendimento na oportunidade
ALTER TABLE oportunidades
  ADD COLUMN primeira_resposta_origem ENUM('crm','celular','anotacao','etapa') NULL AFTER primeira_resposta_em,
  ADD COLUMN primeira_resposta_usuario_id INT UNSIGNED NULL AFTER primeira_resposta_origem,
  ADD COLUMN primeira_resposta_min INT UNSIGNED NULL COMMENT 'Minutos de expediente até a 1ª resposta' AFTER primeira_resposta_usuario_id,
  ADD COLUMN msgs_fora_horario INT UNSIGNED NOT NULL DEFAULT 0 AFTER primeira_resposta_min,
  ADD COLUMN followups_sem_resposta SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER msgs_fora_horario,
  ADD CONSTRAINT fk_oport_resp_usuario FOREIGN KEY (primeira_resposta_usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL;

-- Respostas rápidas (atalho "/" no campo de mensagem)
CREATE TABLE respostas_rapidas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  atalho VARCHAR(40) NOT NULL,
  texto TEXT NOT NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  criado_por INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_respostas_atalho (atalho),
  CONSTRAINT fk_respostas_criado_por FOREIGN KEY (criado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Configurações do WhatsApp (sem segredos: token e app secret ficam só no app/config.php)
INSERT INTO configuracoes (chave, valor) VALUES
  ('whatsapp_phone_number_id', ''),
  ('whatsapp_waba_id', ''),
  ('whatsapp_app_id', ''),
  ('whatsapp_graph_versao', 'v27.0'),
  ('whatsapp_verify_token', ''),
  ('whatsapp_templates_ativos', '0'),
  ('whatsapp_cota_servico_mensal', '1000'),
  ('whatsapp_retencao_midia_dias', '180'),
  ('whatsapp_alerta_espaco_mb', '2048')
ON DUPLICATE KEY UPDATE valor = valor;
