-- 016_financeiro_formularios.sql
-- Lote 3 (v1.3.0, financeiro, comissões e formulários). Só acrescenta: nenhuma tabela, coluna ou dado é apagado ou renomeado.
-- 3.1 Financeiro do pedido: entrada e parcelas (vencimento, forma, situação) e recebimentos (data, valor, forma).
--     O CRM só REGISTRA o que foi combinado e recebido: não cobra, não emite boleto e não envia mensagem.
--     Recebimento nunca é apagado: o estorno marca estornado_em. Parcela da venda cancelada vira "cancelada".
-- 3.2 Comissões: percentual por vendedor (comissao_percentual, padrão 0%) e uma linha por recebimento
--     (base, %, valor, pendente/paga/estornada, competência = mês do recebimento). Estorno de comissão já paga
--     entra como linha negativa (tipo estorno) na competência do estorno.
-- 3.3 Formulário do site: consentimento LGPD de cada envio (data, IP, versão do texto) e a origem "Site".
-- 3.4 Lead Ads da Meta (desligado até a usuária ligar no config.php): leads recebidos pelo webhook e a origem
--     "Meta Ads (Formulário)".
-- Compatível com MySQL 8 e MariaDB 10.6+ (modelo da 011/014/015). Pode rodar de novo sem erro.

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci; -- mesma conexão do sistema (Db); import manual não estraga os acentos

CREATE TABLE IF NOT EXISTS financeiro_parcelas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pedido_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(10) NOT NULL DEFAULT 'parcela' COMMENT 'entrada ou parcela',
  numero SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = entrada; 1..n = parcelas',
  vencimento DATE NOT NULL,
  valor DECIMAL(12,2) NOT NULL,
  forma VARCHAR(10) NOT NULL COMMENT 'pix, boleto, cartao ou dinheiro',
  status VARCHAR(10) NOT NULL DEFAULT 'aberta' COMMENT 'aberta, paga ou cancelada',
  recebido DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Quanto dos recebimentos cobre esta parcela (calculado, em ordem de vencimento)',
  paga_em DATE NULL COMMENT 'Data do recebimento que completou a parcela',
  cancelada_em DATETIME NULL,
  cancelada_motivo VARCHAR(255) NULL,
  criado_por INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_fin_parc_pedido (pedido_id, status),
  KEY idx_fin_parc_venc (status, vencimento),
  CONSTRAINT fk_fin_parc_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS financeiro_recebimentos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pedido_id INT UNSIGNED NOT NULL,
  parcela_id INT UNSIGNED NULL,
  data_recebimento DATE NOT NULL,
  valor DECIMAL(12,2) NOT NULL,
  forma VARCHAR(10) NOT NULL,
  observacao VARCHAR(255) NULL,
  estornado_em DATETIME NULL,
  estornado_por INT UNSIGNED NULL,
  estorno_motivo VARCHAR(255) NULL,
  criado_por INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_fin_rec_pedido (pedido_id),
  KEY idx_fin_rec_parcela (parcela_id),
  KEY idx_fin_rec_data (data_recebimento),
  CONSTRAINT fk_fin_rec_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos (id) ON DELETE CASCADE,
  CONSTRAINT fk_fin_rec_parcela FOREIGN KEY (parcela_id) REFERENCES financeiro_parcelas (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS comissao_percentual (
  usuario_id INT UNSIGNED NOT NULL,
  percentual DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  atualizado_por INT UNSIGNED NULL,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id),
  CONSTRAINT fk_com_perc_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS comissoes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  recebimento_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(10) NOT NULL DEFAULT 'comissao' COMMENT 'comissao ou estorno (desconto de comissão já paga)',
  pedido_id INT UNSIGNED NOT NULL,
  vendedor_id INT UNSIGNED NULL,
  base DECIMAL(12,2) NOT NULL COMMENT 'Valor recebido (negativo no estorno)',
  percentual DECIMAL(5,2) NOT NULL,
  valor DECIMAL(12,2) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'pendente' COMMENT 'pendente, paga ou estornada',
  competencia CHAR(7) NOT NULL COMMENT 'AAAA-MM do recebimento (ou do estorno)',
  paga_em DATETIME NULL,
  paga_por INT UNSIGNED NULL,
  estornada_em DATETIME NULL,
  estorno_motivo VARCHAR(255) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_comissoes_receb_tipo (recebimento_id, tipo),
  KEY idx_comissoes_vend_comp (vendedor_id, competencia),
  KEY idx_comissoes_pedido (pedido_id, status),
  CONSTRAINT fk_comissoes_receb FOREIGN KEY (recebimento_id) REFERENCES financeiro_recebimentos (id) ON DELETE CASCADE,
  CONSTRAINT fk_comissoes_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos (id) ON DELETE CASCADE,
  CONSTRAINT fk_comissoes_vendedor FOREIGN KEY (vendedor_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lead_consentimentos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  contato_id INT UNSIGNED NOT NULL,
  oportunidade_id INT UNSIGNED NULL,
  origem VARCHAR(20) NOT NULL COMMENT 'site',
  texto_versao VARCHAR(20) NOT NULL COMMENT 'Versão do texto de consentimento mostrado',
  ip VARCHAR(45) NULL,
  navegador VARCHAR(255) NULL,
  pagina VARCHAR(255) NULL COMMENT 'Página do site de onde veio o envio',
  consentido_em DATETIME NOT NULL COMMENT 'UTC',
  PRIMARY KEY (id),
  KEY idx_lead_consent_contato (contato_id),
  CONSTRAINT fk_lead_consent_contato FOREIGN KEY (contato_id) REFERENCES contatos (id) ON DELETE CASCADE,
  CONSTRAINT fk_lead_consent_oport FOREIGN KEY (oportunidade_id) REFERENCES oportunidades (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leadads_leads (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  leadgen_id VARCHAR(40) NOT NULL,
  page_id VARCHAR(40) NULL,
  form_id VARCHAR(40) NULL,
  anuncio_id VARCHAR(32) NULL,
  conjunto_id VARCHAR(32) NULL,
  campanha_id VARCHAR(32) NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'pendente' COMMENT 'pendente, sem_token, criado, existente ou erro',
  tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0,
  oportunidade_id INT UNSIGNED NULL,
  erro VARCHAR(255) NULL,
  recebido_em DATETIME NOT NULL COMMENT 'UTC',
  processado_em DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_leadads_leadgen (leadgen_id),
  KEY idx_leadads_status (status, tentativas),
  CONSTRAINT fk_leadads_oport FOREIGN KEY (oportunidade_id) REFERENCES oportunidades (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Origens novas, antes de "Outro" (Outro desce uma posição), só se ainda não existem
SET @faltam = (SELECT 2 - COUNT(*) FROM listas WHERE tipo = 'origem' AND valor IN ('Site', 'Meta Ads (Formulário)'));
SET @ordemOutro = (SELECT MIN(ordem) FROM listas WHERE tipo = 'origem' AND valor = 'Outro');
SET @ordemFim = (SELECT COALESCE(MAX(ordem), 0) + 1 FROM listas WHERE tipo = 'origem');
UPDATE listas SET ordem = ordem + @faltam WHERE tipo = 'origem' AND @faltam > 0 AND @ordemOutro IS NOT NULL AND ordem >= @ordemOutro;
INSERT INTO listas (tipo, valor, ordem, ativo)
SELECT 'origem', 'Site', COALESCE(@ordemOutro, @ordemFim), 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM listas WHERE tipo = 'origem' AND valor = 'Site');
INSERT INTO listas (tipo, valor, ordem, ativo)
SELECT 'origem', 'Meta Ads (Formulário)', COALESCE(@ordemOutro, @ordemFim) + 1, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM listas WHERE tipo = 'origem' AND valor = 'Meta Ads (Formulário)');
-- O sistema reconhece as origens pelo id (o gestor pode renomear o texto em Configurações > Listas)
INSERT INTO configuracoes (chave, valor)
SELECT 'origem_site_id', CAST(id AS CHAR) FROM listas WHERE tipo = 'origem' AND valor = 'Site'
ON DUPLICATE KEY UPDATE chave = chave;
INSERT INTO configuracoes (chave, valor)
SELECT 'origem_leadads_id', CAST(id AS CHAR) FROM listas WHERE tipo = 'origem' AND valor = 'Meta Ads (Formulário)'
ON DUPLICATE KEY UPDATE chave = chave;
