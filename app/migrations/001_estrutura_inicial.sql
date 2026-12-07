-- 001_estrutura_inicial.sql
-- CRM Mobi Hauss - Etapa 1: todas as tabelas do sistema (inclusive as usadas nas etapas seguintes).
-- Datas e horas sempre em UTC. Valores em DECIMAL(12,2).
-- Não altere esta migration depois de entregue: crie a 002, 003...

SET NAMES utf8mb4;

-- ---------------------------------------------------------------
-- Usuários e acesso
-- ---------------------------------------------------------------
CREATE TABLE usuarios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  senha_hash VARCHAR(255) NOT NULL,
  perfil ENUM('gestor','vendedor') NOT NULL DEFAULT 'vendedor',
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  ultimo_login_em DATETIME NULL,
  tentativas_login TINYINT UNSIGNED NOT NULL DEFAULT 0,
  bloqueado_ate DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuarios_email (email),
  KEY idx_usuarios_perfil (perfil)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tokens de recuperação de senha (guarda só o hash do token)
CREATE TABLE senha_tokens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expira_em DATETIME NOT NULL,
  usado_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_senha_tokens_hash (token_hash),
  KEY idx_senha_tokens_usuario (usuario_id),
  CONSTRAINT fk_senha_tokens_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "Lembrar de mim": seletor público + hash do validador
CREATE TABLE lembrar_tokens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT UNSIGNED NOT NULL,
  seletor CHAR(24) NOT NULL,
  validador_hash CHAR(64) NOT NULL,
  expira_em DATETIME NOT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lembrar_seletor (seletor),
  KEY idx_lembrar_usuario (usuario_id),
  CONSTRAINT fk_lembrar_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Limite de tentativas por IP (login e recuperação de senha). IP guardado como hash.
CREATE TABLE tentativas_acesso (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  acao VARCHAR(30) NOT NULL,
  ip_hash CHAR(64) NOT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_tentativas_busca (acao, ip_hash, criado_em),
  KEY idx_tentativas_criado (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- Configurações gerais (chave/valor)
-- ---------------------------------------------------------------
CREATE TABLE configuracoes (
  chave VARCHAR(80) NOT NULL,
  valor TEXT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (chave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- Listas configuráveis (linha, origem, motivos...)
-- ---------------------------------------------------------------
CREATE TABLE listas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tipo VARCHAR(40) NOT NULL,
  valor VARCHAR(120) NOT NULL,
  ordem INT NOT NULL DEFAULT 0,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  margem_percentual DECIMAL(5,2) NULL COMMENT 'Usada só no tipo linha',
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_listas_tipo_valor (tipo, valor),
  KEY idx_listas_tipo (tipo, ativo, ordem)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- Funis e etapas
-- ---------------------------------------------------------------
CREATE TABLE funis (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome VARCHAR(80) NOT NULL,
  tipo_produto_id INT UNSIGNED NULL COMMENT 'Tipo de produto padrão (listas.tipo = tipo_produto)',
  ordem INT NOT NULL DEFAULT 0,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_funis_tipo_produto (tipo_produto_id),
  CONSTRAINT fk_funis_tipo_produto FOREIGN KEY (tipo_produto_id) REFERENCES listas (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE etapas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  funil_id INT UNSIGNED NOT NULL,
  nome VARCHAR(80) NOT NULL,
  ordem INT NOT NULL DEFAULT 0,
  tipo ENUM('aberta','ganho','perdido','nao_qualificado','cancelado') NOT NULL DEFAULT 'aberta',
  cor CHAR(7) NOT NULL DEFAULT '#6c757d',
  probabilidade TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 a 100 (%)',
  exige_valor_orcamento TINYINT(1) NOT NULL DEFAULT 0,
  exige_motivo TINYINT(1) NOT NULL DEFAULT 0,
  marca_qualificado TINYINT(1) NOT NULL DEFAULT 0,
  ativa TINYINT(1) NOT NULL DEFAULT 1,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_etapas_funil (funil_id, ordem),
  KEY idx_etapas_tipo (tipo),
  CONSTRAINT fk_etapas_funil FOREIGN KEY (funil_id) REFERENCES funis (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- Contatos e oportunidades
-- ---------------------------------------------------------------
CREATE TABLE contatos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome VARCHAR(150) NOT NULL,
  whatsapp VARCHAR(20) NULL COMMENT 'E.164, ex.: +5511999998888',
  whatsapp_variante VARCHAR(20) NULL COMMENT 'Mesmo celular com/sem o 9º dígito',
  contato_mesclado_em_id INT UNSIGNED NULL,
  email VARCHAR(190) NULL,
  cidade VARCHAR(100) NULL,
  uf CHAR(2) NULL,
  bairro VARCHAR(100) NULL,
  cep CHAR(8) NULL,
  endereco VARCHAR(255) NULL,
  aniversario DATE NULL,
  cliente_recorrente TINYINT(1) NOT NULL DEFAULT 0,
  consentimento_origem VARCHAR(120) NULL,
  observacoes TEXT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  excluido_em DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_contatos_whatsapp (whatsapp),
  KEY idx_contatos_whatsapp_variante (whatsapp_variante),
  KEY idx_contatos_nome (nome),
  KEY idx_contatos_email (email),
  KEY idx_contatos_cidade (cidade),
  KEY idx_contatos_mesclado (contato_mesclado_em_id),
  KEY idx_contatos_criado (criado_em),
  CONSTRAINT fk_contatos_mesclado FOREIGN KEY (contato_mesclado_em_id) REFERENCES contatos (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE oportunidades (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  contato_id INT UNSIGNED NOT NULL,
  funil_id INT UNSIGNED NOT NULL,
  etapa_id INT UNSIGNED NOT NULL,
  vendedor_id INT UNSIGNED NULL,
  titulo VARCHAR(150) NULL,
  linha_principal_id INT UNSIGNED NULL,
  tipo_produto_id INT UNSIGNED NULL,
  origem_id INT UNSIGNED NULL,
  situacao_imovel_id INT UNSIGNED NULL,
  prazo_previsto DATE NULL,
  faixa_orcamento_id INT UNSIGNED NULL,
  qualificado TINYINT(1) NULL COMMENT 'null = não avaliado, 0 = não, 1 = sim',
  motivo_nao_qualificado_id INT UNSIGNED NULL,
  valor_orcamento DECIMAL(12,2) NULL,
  orcamento_enviado_em DATETIME NULL,
  valor_venda DECIMAL(12,2) NULL,
  data_venda DATE NULL,
  motivo_perda_id INT UNSIGNED NULL,
  motivo_obs VARCHAR(255) NULL,
  arquiteto_parceiro VARCHAR(150) NULL,
  concorrentes VARCHAR(255) NULL,
  is_teste TINYINT(1) NOT NULL DEFAULT 0,
  etapa_alterada_em DATETIME NULL,
  primeira_mensagem_em DATETIME NULL,
  primeira_resposta_em DATETIME NULL,
  ultimo_contato_em DATETIME NULL,
  campanha_id VARCHAR(32) NULL,
  conjunto_id VARCHAR(32) NULL,
  anuncio_id VARCHAR(32) NULL,
  ctwa_clid VARCHAR(255) NULL,
  atribuicao_tipo ENUM('ctwa','frase','manual','nenhuma') NOT NULL DEFAULT 'nenhuma',
  venda_presencial TINYINT(1) NOT NULL DEFAULT 0,
  fechado_em DATETIME NULL,
  cancelado_em DATETIME NULL,
  motivo_cancelamento_id INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  excluido_em DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_oport_contato (contato_id),
  KEY idx_oport_funil_etapa (funil_id, etapa_id),
  KEY idx_oport_etapa (etapa_id),
  KEY idx_oport_vendedor (vendedor_id),
  KEY idx_oport_linha (linha_principal_id),
  KEY idx_oport_tipo_produto (tipo_produto_id),
  KEY idx_oport_origem (origem_id),
  KEY idx_oport_situacao (situacao_imovel_id),
  KEY idx_oport_faixa (faixa_orcamento_id),
  KEY idx_oport_motivo_nq (motivo_nao_qualificado_id),
  KEY idx_oport_motivo_perda (motivo_perda_id),
  KEY idx_oport_motivo_canc (motivo_cancelamento_id),
  KEY idx_oport_campanha (campanha_id),
  KEY idx_oport_conjunto (conjunto_id),
  KEY idx_oport_anuncio (anuncio_id),
  KEY idx_oport_criado (criado_em),
  KEY idx_oport_data_venda (data_venda),
  KEY idx_oport_excluido (excluido_em),
  KEY idx_oport_atualizado (atualizado_em),
  CONSTRAINT fk_oport_contato FOREIGN KEY (contato_id) REFERENCES contatos (id) ON DELETE CASCADE,
  CONSTRAINT fk_oport_funil FOREIGN KEY (funil_id) REFERENCES funis (id) ON DELETE RESTRICT,
  CONSTRAINT fk_oport_etapa FOREIGN KEY (etapa_id) REFERENCES etapas (id) ON DELETE RESTRICT,
  CONSTRAINT fk_oport_vendedor FOREIGN KEY (vendedor_id) REFERENCES usuarios (id) ON DELETE SET NULL,
  CONSTRAINT fk_oport_linha FOREIGN KEY (linha_principal_id) REFERENCES listas (id) ON DELETE SET NULL,
  CONSTRAINT fk_oport_tipo_produto FOREIGN KEY (tipo_produto_id) REFERENCES listas (id) ON DELETE SET NULL,
  CONSTRAINT fk_oport_origem FOREIGN KEY (origem_id) REFERENCES listas (id) ON DELETE SET NULL,
  CONSTRAINT fk_oport_situacao FOREIGN KEY (situacao_imovel_id) REFERENCES listas (id) ON DELETE SET NULL,
  CONSTRAINT fk_oport_faixa FOREIGN KEY (faixa_orcamento_id) REFERENCES listas (id) ON DELETE SET NULL,
  CONSTRAINT fk_oport_motivo_nq FOREIGN KEY (motivo_nao_qualificado_id) REFERENCES listas (id) ON DELETE SET NULL,
  CONSTRAINT fk_oport_motivo_perda FOREIGN KEY (motivo_perda_id) REFERENCES listas (id) ON DELETE SET NULL,
  CONSTRAINT fk_oport_motivo_canc FOREIGN KEY (motivo_cancelamento_id) REFERENCES listas (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vários ambientes por negócio (cozinha + quarto + closet); a soma dos valores é o valor da venda
CREATE TABLE oportunidade_ambientes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oportunidade_id INT UNSIGNED NOT NULL,
  linha_id INT UNSIGNED NULL,
  descricao VARCHAR(255) NULL,
  valor DECIMAL(12,2) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_amb_oport (oportunidade_id),
  KEY idx_amb_linha (linha_id),
  CONSTRAINT fk_amb_oport FOREIGN KEY (oportunidade_id) REFERENCES oportunidades (id) ON DELETE CASCADE,
  CONSTRAINT fk_amb_linha FOREIGN KEY (linha_id) REFERENCES listas (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Propostas versionadas; valor_orcamento da oportunidade = última versão enviada
CREATE TABLE propostas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oportunidade_id INT UNSIGNED NOT NULL,
  versao SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  valor DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  desconto DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  valor_final DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  enviada_em DATETIME NULL,
  valida_ate DATE NULL,
  status ENUM('rascunho','enviada','aceita','recusada','substituida') NOT NULL DEFAULT 'rascunho',
  arquivo VARCHAR(255) NULL,
  observacao TEXT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_propostas_versao (oportunidade_id, versao),
  KEY idx_propostas_status (status),
  KEY idx_propostas_valida (valida_ate),
  CONSTRAINT fk_propostas_oport FOREIGN KEY (oportunidade_id) REFERENCES oportunidades (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Todo clique em anúncio fica registrado, mesmo quando não muda a origem
CREATE TABLE toques_anuncio (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  contato_id INT UNSIGNED NOT NULL,
  oportunidade_id INT UNSIGNED NULL,
  referral_id INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_toques_contato (contato_id),
  KEY idx_toques_oport (oportunidade_id),
  KEY idx_toques_referral (referral_id),
  KEY idx_toques_criado (criado_em),
  CONSTRAINT fk_toques_contato FOREIGN KEY (contato_id) REFERENCES contatos (id) ON DELETE CASCADE,
  CONSTRAINT fk_toques_oport FOREIGN KEY (oportunidade_id) REFERENCES oportunidades (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- Agenda e pós-venda
-- ---------------------------------------------------------------
CREATE TABLE compromissos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oportunidade_id INT UNSIGNED NULL,
  tipo ENUM('visita','medicao','apresentacao','entrega','montagem','assistencia') NOT NULL,
  inicio DATETIME NOT NULL,
  fim DATETIME NULL,
  responsavel INT UNSIGNED NULL COMMENT 'usuarios.id',
  endereco VARCHAR(255) NULL,
  status ENUM('agendado','realizado','nao_compareceu','cancelado') NOT NULL DEFAULT 'agendado',
  observacao TEXT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_comp_oport (oportunidade_id),
  KEY idx_comp_inicio (inicio),
  KEY idx_comp_responsavel (responsavel, inicio),
  CONSTRAINT fk_comp_oport FOREIGN KEY (oportunidade_id) REFERENCES oportunidades (id) ON DELETE CASCADE,
  CONSTRAINT fk_comp_responsavel FOREIGN KEY (responsavel) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pedidos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oportunidade_id INT UNSIGNED NOT NULL,
  numero VARCHAR(30) NULL,
  data_contrato DATE NULL,
  prazo_entrega DATE NULL,
  status ENUM('contrato','em_producao','pronto','entregue','montado','concluido') NOT NULL DEFAULT 'contrato',
  data_entrega DATE NULL,
  data_montagem DATE NULL,
  montador VARCHAR(120) NULL,
  nps TINYINT UNSIGNED NULL COMMENT '0 a 10',
  avaliacao_google_pedida TINYINT(1) NOT NULL DEFAULT 0,
  foto_ambiente_recebida TINYINT(1) NOT NULL DEFAULT 0,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pedidos_numero (numero),
  KEY idx_pedidos_oport (oportunidade_id),
  KEY idx_pedidos_status (status),
  KEY idx_pedidos_prazo (prazo_entrega),
  CONSTRAINT fk_pedidos_oport FOREIGN KEY (oportunidade_id) REFERENCES oportunidades (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE assistencias (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pedido_id INT UNSIGNED NOT NULL,
  descricao TEXT NOT NULL,
  status ENUM('aberta','agendada','resolvida') NOT NULL DEFAULT 'aberta',
  aberta_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolvida_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_assist_pedido (pedido_id),
  KEY idx_assist_status (status),
  CONSTRAINT fk_assist_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- Histórico, anotações, tarefas e metas
-- ---------------------------------------------------------------
CREATE TABLE historico_etapas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oportunidade_id INT UNSIGNED NOT NULL,
  etapa_de INT UNSIGNED NULL,
  etapa_para INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_hist_oport (oportunidade_id, criado_em),
  KEY idx_hist_de (etapa_de),
  KEY idx_hist_para (etapa_para),
  KEY idx_hist_usuario (usuario_id),
  KEY idx_hist_criado (criado_em),
  CONSTRAINT fk_hist_oport FOREIGN KEY (oportunidade_id) REFERENCES oportunidades (id) ON DELETE CASCADE,
  CONSTRAINT fk_hist_de FOREIGN KEY (etapa_de) REFERENCES etapas (id) ON DELETE RESTRICT,
  CONSTRAINT fk_hist_para FOREIGN KEY (etapa_para) REFERENCES etapas (id) ON DELETE RESTRICT,
  CONSTRAINT fk_hist_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE anotacoes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oportunidade_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NULL,
  tipo_id INT UNSIGNED NULL COMMENT 'listas.tipo = tipo_anotacao',
  texto TEXT NOT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_anot_oport (oportunidade_id, criado_em),
  KEY idx_anot_usuario (usuario_id),
  KEY idx_anot_tipo (tipo_id),
  CONSTRAINT fk_anot_oport FOREIGN KEY (oportunidade_id) REFERENCES oportunidades (id) ON DELETE CASCADE,
  CONSTRAINT fk_anot_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL,
  CONSTRAINT fk_anot_tipo FOREIGN KEY (tipo_id) REFERENCES listas (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tarefas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oportunidade_id INT UNSIGNED NULL,
  usuario_id INT UNSIGNED NULL,
  titulo VARCHAR(200) NOT NULL,
  tipo VARCHAR(40) NOT NULL DEFAULT 'outro',
  vence_em DATETIME NULL,
  concluida_em DATETIME NULL,
  origem ENUM('manual','automatica') NOT NULL DEFAULT 'manual',
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_tarefas_oport (oportunidade_id),
  KEY idx_tarefas_usuario_vence (usuario_id, concluida_em, vence_em),
  KEY idx_tarefas_vence (vence_em),
  KEY idx_tarefas_criado (criado_em),
  CONSTRAINT fk_tarefas_oport FOREIGN KEY (oportunidade_id) REFERENCES oportunidades (id) ON DELETE CASCADE,
  CONSTRAINT fk_tarefas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE metas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  mes CHAR(7) NOT NULL COMMENT 'YYYY-MM',
  usuario_id INT UNSIGNED NULL COMMENT 'null = meta da loja',
  meta_vendas_qtd INT UNSIGNED NULL,
  meta_vendas_valor DECIMAL(12,2) NULL,
  usuario_chave INT UNSIGNED AS (IFNULL(usuario_id, 0)) STORED COMMENT 'Garante uma meta da loja por mês',
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_metas_mes_usuario (mes, usuario_chave),
  KEY idx_metas_usuario (usuario_id),
  CONSTRAINT fk_metas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- WhatsApp
-- ---------------------------------------------------------------
CREATE TABLE conversas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  contato_id INT UNSIGNED NOT NULL,
  oportunidade_id INT UNSIGNED NULL,
  wa_id VARCHAR(20) NOT NULL,
  status ENUM('aberta','aguardando','encerrada') NOT NULL DEFAULT 'aberta',
  janela_expira_em DATETIME NULL,
  janela_tipo ENUM('servico','anuncio') NULL,
  ultima_msg_em DATETIME NULL,
  ultima_msg_de ENUM('cliente','empresa') NULL,
  nao_lidas INT UNSIGNED NOT NULL DEFAULT 0,
  atribuida_a INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_conv_contato (contato_id),
  KEY idx_conv_oport (oportunidade_id),
  KEY idx_conv_wa (wa_id),
  KEY idx_conv_status_ultima (status, ultima_msg_em),
  KEY idx_conv_atribuida (atribuida_a),
  KEY idx_conv_atualizado (atualizado_em),
  CONSTRAINT fk_conv_contato FOREIGN KEY (contato_id) REFERENCES contatos (id) ON DELETE CASCADE,
  CONSTRAINT fk_conv_oport FOREIGN KEY (oportunidade_id) REFERENCES oportunidades (id) ON DELETE SET NULL,
  CONSTRAINT fk_conv_atribuida FOREIGN KEY (atribuida_a) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mensagens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  conversa_id INT UNSIGNED NOT NULL,
  wamid VARCHAR(191) NULL,
  direcao ENUM('entrada','saida') NOT NULL,
  origem ENUM('crm','celular','template','sistema') NOT NULL DEFAULT 'crm',
  tipo VARCHAR(30) NOT NULL DEFAULT 'text',
  texto TEXT NULL,
  midia_id VARCHAR(191) NULL,
  midia_caminho VARCHAR(255) NULL,
  midia_mime VARCHAR(100) NULL,
  template_nome VARCHAR(120) NULL,
  categoria_cobranca VARCHAR(40) NULL,
  cobravel TINYINT(1) NULL,
  status ENUM('recebida','enviada','entregue','lida','falhou') NOT NULL DEFAULT 'recebida',
  erro VARCHAR(255) NULL,
  usuario_id INT UNSIGNED NULL,
  enviada_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_mensagens_wamid (wamid),
  KEY idx_msg_conversa (conversa_id, criado_em),
  KEY idx_msg_usuario (usuario_id),
  KEY idx_msg_criado (criado_em),
  CONSTRAINT fk_msg_conversa FOREIGN KEY (conversa_id) REFERENCES conversas (id) ON DELETE CASCADE,
  CONSTRAINT fk_msg_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE referrals (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  mensagem_id INT UNSIGNED NULL,
  conversa_id INT UNSIGNED NULL,
  source_id VARCHAR(64) NULL,
  source_type VARCHAR(30) NULL,
  source_url VARCHAR(500) NULL,
  headline VARCHAR(255) NULL,
  body TEXT NULL,
  media_type VARCHAR(30) NULL,
  ctwa_clid VARCHAR(255) NULL,
  payload_json JSON NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ref_mensagem (mensagem_id),
  KEY idx_ref_conversa (conversa_id),
  KEY idx_ref_source (source_id),
  KEY idx_ref_criado (criado_em),
  CONSTRAINT fk_ref_mensagem FOREIGN KEY (mensagem_id) REFERENCES mensagens (id) ON DELETE CASCADE,
  CONSTRAINT fk_ref_conversa FOREIGN KEY (conversa_id) REFERENCES conversas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE toques_anuncio
  ADD CONSTRAINT fk_toques_referral FOREIGN KEY (referral_id) REFERENCES referrals (id) ON DELETE SET NULL;

-- ---------------------------------------------------------------
-- Meta Marketing API
-- ---------------------------------------------------------------
CREATE TABLE meta_campanhas (
  id VARCHAR(32) NOT NULL COMMENT 'ID da Meta',
  nome VARCHAR(255) NOT NULL,
  status VARCHAR(30) NULL,
  objetivo VARCHAR(60) NULL,
  linha_id INT UNSIGNED NULL,
  frase_inicial VARCHAR(255) NULL COMMENT 'Atribuição plano B',
  criado_meta_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_mcamp_linha (linha_id),
  CONSTRAINT fk_mcamp_linha FOREIGN KEY (linha_id) REFERENCES listas (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE meta_conjuntos (
  id VARCHAR(32) NOT NULL,
  campanha_id VARCHAR(32) NULL COMMENT 'pai',
  nome VARCHAR(255) NOT NULL,
  status VARCHAR(30) NULL,
  linha_id INT UNSIGNED NULL,
  frase_inicial VARCHAR(255) NULL,
  criado_meta_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_mconj_campanha (campanha_id),
  KEY idx_mconj_linha (linha_id),
  CONSTRAINT fk_mconj_campanha FOREIGN KEY (campanha_id) REFERENCES meta_campanhas (id) ON DELETE SET NULL,
  CONSTRAINT fk_mconj_linha FOREIGN KEY (linha_id) REFERENCES listas (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE meta_anuncios (
  id VARCHAR(32) NOT NULL,
  conjunto_id VARCHAR(32) NULL COMMENT 'pai',
  campanha_id VARCHAR(32) NULL,
  nome VARCHAR(255) NOT NULL,
  status VARCHAR(30) NULL,
  linha_id INT UNSIGNED NULL,
  frase_inicial VARCHAR(255) NULL,
  criado_meta_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_manun_conjunto (conjunto_id),
  KEY idx_manun_campanha (campanha_id),
  KEY idx_manun_linha (linha_id),
  CONSTRAINT fk_manun_conjunto FOREIGN KEY (conjunto_id) REFERENCES meta_conjuntos (id) ON DELETE SET NULL,
  CONSTRAINT fk_manun_campanha FOREIGN KEY (campanha_id) REFERENCES meta_campanhas (id) ON DELETE SET NULL,
  CONSTRAINT fk_manun_linha FOREIGN KEY (linha_id) REFERENCES listas (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A data é a data local no fuso da conta de anúncios (America/Sao_Paulo), não UTC
CREATE TABLE meta_insights_diarios (
  data DATE NOT NULL,
  nivel ENUM('campanha','conjunto','anuncio') NOT NULL,
  objeto_id VARCHAR(32) NOT NULL,
  investimento DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  impressoes INT UNSIGNED NOT NULL DEFAULT 0,
  alcance INT UNSIGNED NOT NULL DEFAULT 0,
  cliques_link INT UNSIGNED NOT NULL DEFAULT 0,
  conversas_iniciadas INT UNSIGNED NOT NULL DEFAULT 0,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (data, nivel, objeto_id),
  KEY idx_minsights_objeto (nivel, objeto_id, data)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- API de Conversões, webhooks e auditoria
-- ---------------------------------------------------------------
CREATE TABLE eventos_conversao (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oportunidade_id INT UNSIGNED NULL,
  evento VARCHAR(60) NOT NULL,
  event_id VARCHAR(100) NOT NULL,
  valor DECIMAL(12,2) NULL,
  payload_json JSON NULL,
  status ENUM('pendente','enviado','falhou') NOT NULL DEFAULT 'pendente',
  tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0,
  resposta TEXT NULL,
  enviado_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_eventos_event_id (event_id),
  KEY idx_eventos_oport (oportunidade_id),
  KEY idx_eventos_status (status, criado_em),
  CONSTRAINT fk_eventos_oport FOREIGN KEY (oportunidade_id) REFERENCES oportunidades (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE webhook_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  origem VARCHAR(30) NOT NULL,
  payload_json LONGTEXT NOT NULL,
  processado TINYINT(1) NOT NULL DEFAULT 0,
  erro TEXT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_webhook_pendentes (processado, id),
  KEY idx_webhook_criado (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE auditoria (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT UNSIGNED NULL,
  acao VARCHAR(60) NOT NULL,
  entidade VARCHAR(60) NULL,
  entidade_id VARCHAR(40) NULL,
  dados_json JSON NULL,
  ip VARCHAR(45) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_aud_usuario (usuario_id),
  KEY idx_aud_entidade (entidade, entidade_id),
  KEY idx_aud_criado (criado_em),
  CONSTRAINT fk_aud_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- Seeds
-- ---------------------------------------------------------------
INSERT INTO configuracoes (chave, valor) VALUES
  ('alerta_sem_atendimento_min', '10'),
  ('fuso_horario', 'America/Sao_Paulo'),
  ('horario_comercial', '{"seg":["08:00","18:00"],"ter":["08:00","18:00"],"qua":["08:00","18:00"],"qui":["08:00","18:00"],"sex":["08:00","18:00"],"sab":null,"dom":null}'),
  ('empresa_nome', 'Mobi Hauss'),
  ('empresa_cnpj', ''),
  ('empresa_whatsapp', ''),
  ('empresa_email', ''),
  ('empresa_endereco', ''),
  ('empresa_cidade', ''),
  ('empresa_uf', '');

INSERT INTO listas (tipo, valor, ordem) VALUES
  ('linha', 'Cozinha', 1), ('linha', 'Quarto casal', 2), ('linha', 'Quarto solteiro/infantil', 3),
  ('linha', 'Closet', 4), ('linha', 'Banheiro', 5), ('linha', 'Sala', 6), ('linha', 'Home office', 7),
  ('linha', 'Área de serviço', 8), ('linha', 'Cama', 9), ('linha', 'Outro', 10),
  ('tipo_produto', 'Planejado', 1), ('tipo_produto', 'Semi-planejado', 2), ('tipo_produto', 'Série', 3),
  ('situacao_imovel', 'Na planta', 1), ('situacao_imovel', 'Em obra', 2), ('situacao_imovel', 'Pronto', 3),
  ('situacao_imovel', 'Reforma', 4), ('situacao_imovel', 'Já mora', 5),
  ('faixa_orcamento', 'Até 5 mil', 1), ('faixa_orcamento', '5 a 15 mil', 2), ('faixa_orcamento', '15 a 30 mil', 3),
  ('faixa_orcamento', '30 a 60 mil', 4), ('faixa_orcamento', 'Acima de 60 mil', 5),
  ('motivo_perda', 'Preço', 1), ('motivo_perda', 'Prazo de entrega', 2), ('motivo_perda', 'Forma de pagamento', 3),
  ('motivo_perda', 'Fechou com concorrente', 4), ('motivo_perda', 'Desistiu/adiou a obra', 5),
  ('motivo_perda', 'Parou de responder', 6), ('motivo_perda', 'Outro', 7),
  ('motivo_nao_qualificado', 'Só curioso', 1), ('motivo_nao_qualificado', 'Fora da área de entrega', 2),
  ('motivo_nao_qualificado', 'Sem orçamento', 3), ('motivo_nao_qualificado', 'Produto que não vendemos', 4),
  ('motivo_nao_qualificado', 'Duplicado', 5), ('motivo_nao_qualificado', 'Spam/engano', 6),
  ('motivo_nao_qualificado', 'Outro', 7),
  ('origem', 'Meta Ads (WhatsApp)', 1), ('origem', 'Meta Ads (Instagram Direct)', 2), ('origem', 'Google Ads', 3),
  ('origem', 'Instagram orgânico', 4), ('origem', 'Indicação', 5), ('origem', 'Loja física', 6),
  ('origem', 'Cliente antigo', 7), ('origem', 'Outro', 8),
  ('tipo_anotacao', 'Nota', 1), ('tipo_anotacao', 'Ligação', 2), ('tipo_anotacao', 'WhatsApp', 3),
  ('tipo_anotacao', 'Visita', 4), ('tipo_anotacao', 'Medição', 5), ('tipo_anotacao', 'E-mail', 6),
  ('motivo_cancelamento', 'Distrato', 1), ('motivo_cancelamento', 'Desistência', 2),
  ('motivo_cancelamento', 'Problema financeiro', 3), ('motivo_cancelamento', 'Prazo', 4),
  ('motivo_cancelamento', 'Outro', 5);

INSERT INTO funis (nome, tipo_produto_id, ordem) VALUES
  ('Planejados', (SELECT id FROM listas WHERE tipo = 'tipo_produto' AND valor = 'Planejado'), 1),
  ('Série', (SELECT id FROM listas WHERE tipo = 'tipo_produto' AND valor = 'Série'), 2);

-- Etapas do funil Planejados
INSERT INTO etapas (funil_id, nome, ordem, tipo, cor, probabilidade, exige_valor_orcamento, exige_motivo, marca_qualificado)
SELECT f.id, e.nome, e.ordem, e.tipo, e.cor, e.prob, e.orc, e.mot, e.qual
FROM funis f
JOIN (
  SELECT 'Novo lead' AS nome, 1 AS ordem, 'aberta' AS tipo, '#0d6efd' AS cor, 0 AS prob, 0 AS orc, 0 AS mot, 0 AS qual
  UNION ALL SELECT 'Primeiro contato', 2, 'aberta', '#0dcaf0', 0, 0, 0, 0
  UNION ALL SELECT 'Qualificado', 3, 'aberta', '#6610f2', 0, 0, 0, 1
  UNION ALL SELECT 'Visita/medição agendada', 4, 'aberta', '#6f42c1', 0, 0, 0, 0
  UNION ALL SELECT 'Medição feita', 5, 'aberta', '#d63384', 0, 0, 0, 0
  UNION ALL SELECT 'Projeto apresentado', 6, 'aberta', '#fd7e14', 0, 1, 0, 0
  UNION ALL SELECT 'Negociação', 7, 'aberta', '#ffc107', 0, 0, 0, 0
  UNION ALL SELECT 'Venda fechada', 8, 'ganho', '#198754', 100, 0, 0, 0
  UNION ALL SELECT 'Perdido', 9, 'perdido', '#dc3545', 0, 0, 1, 0
  UNION ALL SELECT 'Não qualificado', 10, 'nao_qualificado', '#6c757d', 0, 0, 1, 0
  UNION ALL SELECT 'Venda cancelada', 11, 'cancelado', '#343a40', 0, 0, 0, 0
) e
WHERE f.nome = 'Planejados';

-- Etapas do funil Série
INSERT INTO etapas (funil_id, nome, ordem, tipo, cor, probabilidade, exige_valor_orcamento, exige_motivo, marca_qualificado)
SELECT f.id, e.nome, e.ordem, e.tipo, e.cor, e.prob, e.orc, e.mot, e.qual
FROM funis f
JOIN (
  SELECT 'Novo lead' AS nome, 1 AS ordem, 'aberta' AS tipo, '#0d6efd' AS cor, 0 AS prob, 0 AS orc, 0 AS mot, 0 AS qual
  UNION ALL SELECT 'Atendimento', 2, 'aberta', '#0dcaf0', 0, 0, 0, 0
  UNION ALL SELECT 'Qualificado', 3, 'aberta', '#6610f2', 0, 0, 0, 1
  UNION ALL SELECT 'Orçamento enviado', 4, 'aberta', '#fd7e14', 0, 1, 0, 0
  UNION ALL SELECT 'Negociação', 5, 'aberta', '#ffc107', 0, 0, 0, 0
  UNION ALL SELECT 'Venda fechada', 6, 'ganho', '#198754', 100, 0, 0, 0
  UNION ALL SELECT 'Perdido', 7, 'perdido', '#dc3545', 0, 0, 1, 0
  UNION ALL SELECT 'Não qualificado', 8, 'nao_qualificado', '#6c757d', 0, 0, 1, 0
  UNION ALL SELECT 'Venda cancelada', 9, 'cancelado', '#343a40', 0, 0, 0, 0
) e
WHERE f.nome = 'Série';
