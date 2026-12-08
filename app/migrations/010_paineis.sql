-- 010_paineis.sql
-- Etapa 7: painéis de tráfego e atendimento, Início com metas.
-- Cache de 5 min dos painéis (tabela, funciona na hospedagem compartilhada sem extensão extra),
-- índices das consultas agregadas (conferidos com EXPLAIN) e configurações novas, vazias por padrão
-- (meta de ROAS e preço da mensagem do WhatsApp são decisões da usuária).

-- Cache por combinação de filtros + perfil (chave = SHA-256). Linhas vencidas são apagadas pelo próprio sistema.
CREATE TABLE IF NOT EXISTS painel_cache (
  chave CHAR(64) NOT NULL,
  valor MEDIUMTEXT NOT NULL,
  expira_em DATETIME NOT NULL COMMENT 'UTC',
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (chave),
  KEY idx_painel_cache_expira (expira_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Orçamentos pela data do envio (leitura "por data da venda"). Os leads (criado_em) e as vendas (data_venda) já têm
-- índice desde a 001 (idx_oport_criado, idx_oport_data_venda), que o EXPLAIN mostrou serem os escolhidos.
ALTER TABLE oportunidades
  ADD KEY idx_oport_painel_orcamento (orcamento_enviado_em, is_teste, excluido_em);

-- Mapa de calor: mensagens recebidas pelo momento real (enviada_em = horário do WhatsApp)
ALTER TABLE mensagens
  ADD KEY idx_msg_dir_enviada (direcao, enviada_em);

-- Alertas de "Lead sem atendimento" no período
ALTER TABLE notificacoes
  ADD KEY idx_notif_tipo_criado (tipo, criado_em);

INSERT INTO configuracoes (chave, valor) VALUES
  ('painel_meta_roas', ''),
  ('painel_whatsapp_preco_msg', '')
ON DUPLICATE KEY UPDATE valor = valor;
