-- 015_vendas_propostas.sql
-- Lote 2 (v1.2.0, vendas). Só acrescenta: nenhuma tabela, coluna ou dado é apagado ou renomeado.
-- 2.1 Proposta com a marca da loja: condições de pagamento, ambientes da versão (cópia no momento em que foi salva),
--     imagens (renders/fotos) guardadas fora da pasta pública.
-- 2.2 Aceite online: link com token (no banco ficam só a semente e o hash do token; o token depende também da chave
--     do config.php), respostas do cliente (aceite / pedido de ajuste, com data, hora e IP) e a etapa "Proposta aceita"
--     (tipo aberta) antes de "Venda fechada" nos funis que têm essa etapa. As etapas seguintes sobem uma posição na
--     ordem; nenhum lead muda de etapa. A etapa fica marcada (marca_aceite = 1) para não depender do nome.
-- 2.3 Ciclo longo: motivo de perda "Adiou / ainda não é o momento" (antes de "Outro") e a data de retorno do lead.
-- 2.4 Aprovação de desconto: coluna separada (aprovacao_status), sem mexer no ENUM status das propostas.
-- Compatível com MySQL 8 e MariaDB 10.6+: cada ALTER é conferido em information_schema antes (modelo da 011/014).

SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE propostas
  ADD COLUMN condicoes_pagamento TEXT NULL COMMENT ''Condições de pagamento (aparece para o cliente)'',
  ADD COLUMN ambientes_json TEXT NULL COMMENT ''Ambientes e valores da versão (cópia ao salvar)'',
  ADD COLUMN desconto_percentual DECIMAL(6,2) NULL COMMENT ''Desconto em % calculado pelo servidor'',
  ADD COLUMN aprovacao_status VARCHAR(10) NULL COMMENT ''NULL = não precisa; pendente, aprovada ou recusada'',
  ADD COLUMN aprovacao_por INT UNSIGNED NULL COMMENT ''usuarios.id do gestor que aprovou ou recusou'',
  ADD COLUMN aprovacao_em DATETIME NULL,
  ADD COLUMN link_semente CHAR(64) NULL COMMENT ''Semente do link do cliente (o token não fica no banco)'',
  ADD COLUMN link_hash CHAR(64) NULL COMMENT ''sha256 do token do link do cliente'',
  ADD COLUMN link_gerado_em DATETIME NULL,
  ADD COLUMN aceite_em DATETIME NULL COMMENT ''Aceite online (UTC)'',
  ADD COLUMN aceite_ip VARCHAR(45) NULL,
  ADD COLUMN criado_por INT UNSIGNED NULL,
  ADD UNIQUE KEY uq_propostas_link (link_hash),
  ADD KEY idx_propostas_aprovacao (aprovacao_status)', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'propostas' AND COLUMN_NAME = 'link_hash');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS proposta_imagens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  proposta_id INT UNSIGNED NOT NULL,
  arquivo VARCHAR(255) NOT NULL,
  tipo VARCHAR(20) NOT NULL,
  legenda VARCHAR(150) NULL,
  tamanho INT UNSIGNED NOT NULL DEFAULT 0,
  criado_por INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_prop_img_proposta (proposta_id),
  CONSTRAINT fk_prop_img_proposta FOREIGN KEY (proposta_id) REFERENCES propostas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS proposta_respostas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  proposta_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(10) NOT NULL COMMENT 'aceite ou ajuste',
  comentario TEXT NULL,
  ip VARCHAR(45) NULL,
  navegador VARCHAR(255) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_prop_resp_proposta (proposta_id, criado_em),
  CONSTRAINT fk_prop_resp_proposta FOREIGN KEY (proposta_id) REFERENCES propostas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE oportunidades ADD COLUMN retorno_em DATE NULL COMMENT ''Lead adiado: data combinada para retomar'', ADD KEY idx_oport_retorno (retorno_em)', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'oportunidades' AND COLUMN_NAME = 'retorno_em');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE etapas ADD COLUMN marca_aceite TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''Etapa da proposta aceita pelo cliente (aceite online)''', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'etapas' AND COLUMN_NAME = 'marca_aceite');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Etapa "Proposta aceita" logo antes de "Venda fechada" (tipo ganho), em cada funil que ainda não tem a etapa
-- Tabela auxiliar comum (não TEMPORARY: o usuário do banco da hospedagem pode não ter CREATE TEMPORARY TABLES); é apagada no fim
DROP TABLE IF EXISTS tmp_l2_aceite;
CREATE TABLE tmp_l2_aceite (funil_id INT UNSIGNED NOT NULL PRIMARY KEY, ordem INT NOT NULL) ENGINE=InnoDB;
INSERT INTO tmp_l2_aceite (funil_id, ordem)
SELECT e.funil_id, MIN(e.ordem) FROM etapas e
WHERE e.nome = 'Venda fechada' AND e.tipo = 'ganho'
  AND NOT EXISTS (SELECT 1 FROM etapas x WHERE x.funil_id = e.funil_id AND (x.marca_aceite = 1 OR x.nome = 'Proposta aceita'))
GROUP BY e.funil_id;
UPDATE etapas e JOIN tmp_l2_aceite t ON t.funil_id = e.funil_id SET e.ordem = e.ordem + 1 WHERE e.ordem >= t.ordem;
INSERT INTO etapas (funil_id, nome, ordem, tipo, cor, probabilidade, exige_valor_orcamento, exige_motivo, marca_qualificado, ativa, marca_aceite)
SELECT t.funil_id, 'Proposta aceita', t.ordem, 'aberta', '#2e9e6b', 90, 0, 0, 0, 1, 1 FROM tmp_l2_aceite t;
DROP TABLE tmp_l2_aceite;

-- Motivo de perda "Adiou / ainda não é o momento" antes de "Outro" (Outro desce uma posição)
SET @existeAdiou = (SELECT COUNT(*) FROM listas WHERE tipo = 'motivo_perda' AND valor = 'Adiou / ainda não é o momento');
SET @ordemOutro = (SELECT MIN(ordem) FROM listas WHERE tipo = 'motivo_perda' AND valor = 'Outro');
SET @ordemFim = (SELECT COALESCE(MAX(ordem), 0) + 1 FROM listas WHERE tipo = 'motivo_perda');
UPDATE listas SET ordem = ordem + 1 WHERE tipo = 'motivo_perda' AND @existeAdiou = 0 AND @ordemOutro IS NOT NULL AND ordem >= @ordemOutro;
INSERT INTO listas (tipo, valor, ordem, ativo)
SELECT 'motivo_perda', 'Adiou / ainda não é o momento', COALESCE(@ordemOutro, @ordemFim), 1 FROM DUAL WHERE @existeAdiou = 0;
-- O sistema reconhece o motivo pelo id (o gestor pode renomear o texto em Configurações > Listas)
INSERT INTO configuracoes (chave, valor)
SELECT 'motivo_adiou_id', CAST(id AS CHAR) FROM listas WHERE tipo = 'motivo_perda' AND valor = 'Adiou / ainda não é o momento'
ON DUPLICATE KEY UPDATE chave = chave;
