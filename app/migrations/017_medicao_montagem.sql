-- 017_medicao_montagem.sql
-- Lote 4 (v1.4.0, medição e montagem). Só acrescenta: nenhuma tabela, coluna ou dado é apagado ou renomeado.
-- 4.1 Ficha de medição por ambiente (paredes, pontos elétricos/água/gás, observações e fotos), ligada à oportunidade,
--     ao compromisso de medição (um por compromisso) e ao pedido, se houver. Fotos fora da pasta pública.
-- 4.2 Equipes de montagem (própria ou terceirizada), membros (nome; opcionalmente o usuário montador, que fica em
--     uma equipe só) e a equipe do compromisso de montagem (compromissos.equipe_id). O bloqueio de horário da equipe
--     é feito pelo sistema, numa transação que trava a linha da equipe.
-- 4.3 Perfil "montador": o valor entra NO FIM do ENUM de usuarios.perfil (gestor e vendedor continuam iguais; acrescentar
--     no fim não reescreve os dados). Execução da montagem: checklist por ambiente, fotos antes/depois, assinatura do
--     cliente e conclusão (termo de entrega).
-- 4.4 Custo da assistência: peças (descrição, quantidade, custo unitário), mão de obra e total, e a linha do produto.
-- Compatível com MySQL 8 e MariaDB 10.6+ (modelo da 011/015/016). Pode rodar de novo sem erro.

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Perfil montador (só se ainda não existe no ENUM)
SET @sql = (SELECT IF(COUNT(*) = 1, 'ALTER TABLE usuarios MODIFY COLUMN perfil ENUM(''gestor'',''vendedor'',''montador'') NOT NULL DEFAULT ''vendedor''', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'perfil' AND COLUMN_TYPE NOT LIKE '%montador%');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS equipes_montagem (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome VARCHAR(80) NOT NULL,
  tipo VARCHAR(12) NOT NULL DEFAULT 'propria' COMMENT 'propria ou terceirizada',
  telefone VARCHAR(30) NULL,
  observacao VARCHAR(255) NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  criado_por INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_equipes_ativo (ativo, nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS equipe_membros (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  equipe_id INT UNSIGNED NOT NULL,
  nome VARCHAR(120) NOT NULL,
  usuario_id INT UNSIGNED NULL COMMENT 'Usuário com perfil montador (opcional); um usuário fica em uma equipe só',
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_equipe_membro_usuario (usuario_id),
  KEY idx_equipe_membros_equipe (equipe_id),
  CONSTRAINT fk_equipe_membros_equipe FOREIGN KEY (equipe_id) REFERENCES equipes_montagem (id) ON DELETE CASCADE,
  CONSTRAINT fk_equipe_membros_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE compromissos ADD COLUMN equipe_id INT UNSIGNED NULL COMMENT ''Equipe de montagem (Lote 4)'' AFTER responsavel', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'compromissos' AND COLUMN_NAME = 'equipe_id');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE compromissos ADD KEY idx_comp_equipe (equipe_id, inicio)', 'DO 0') FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'compromissos' AND INDEX_NAME = 'idx_comp_equipe');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE compromissos ADD CONSTRAINT fk_comp_equipe FOREIGN KEY (equipe_id) REFERENCES equipes_montagem (id) ON DELETE SET NULL', 'DO 0') FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'compromissos' AND CONSTRAINT_NAME = 'fk_comp_equipe' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS medicoes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oportunidade_id INT UNSIGNED NOT NULL,
  compromisso_id INT UNSIGNED NULL COMMENT 'Compromisso de medição (um só por compromisso)',
  pedido_id INT UNSIGNED NULL,
  observacao TEXT NULL,
  criado_por INT UNSIGNED NULL,
  atualizado_por INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_medicoes_compromisso (compromisso_id),
  KEY idx_medicoes_oport (oportunidade_id),
  KEY idx_medicoes_pedido (pedido_id),
  CONSTRAINT fk_medicoes_oport FOREIGN KEY (oportunidade_id) REFERENCES oportunidades (id) ON DELETE CASCADE,
  CONSTRAINT fk_medicoes_comp FOREIGN KEY (compromisso_id) REFERENCES compromissos (id) ON DELETE SET NULL,
  CONSTRAINT fk_medicoes_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS medicao_ambientes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  medicao_id INT UNSIGNED NOT NULL,
  ambiente_id INT UNSIGNED NULL COMMENT 'oportunidade_ambientes.id, quando escolhido',
  nome VARCHAR(80) NOT NULL,
  paredes_json TEXT NULL COMMENT 'Lista: nome, largura_cm, altura_cm, obs',
  pontos_json TEXT NULL COMMENT 'Lista: tipo (eletrico, agua, gas), posicao, altura_cm, obs',
  observacao TEXT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_med_amb_medicao (medicao_id),
  CONSTRAINT fk_med_amb_medicao FOREIGN KEY (medicao_id) REFERENCES medicoes (id) ON DELETE CASCADE,
  CONSTRAINT fk_med_amb_ambiente FOREIGN KEY (ambiente_id) REFERENCES oportunidade_ambientes (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS medicao_fotos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  medicao_ambiente_id INT UNSIGNED NOT NULL,
  arquivo VARCHAR(255) NOT NULL,
  tamanho INT UNSIGNED NOT NULL DEFAULT 0,
  criado_por INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_med_fotos_amb (medicao_ambiente_id),
  CONSTRAINT fk_med_fotos_amb FOREIGN KEY (medicao_ambiente_id) REFERENCES medicao_ambientes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS montagens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  compromisso_id INT UNSIGNED NOT NULL,
  pedido_id INT UNSIGNED NULL,
  equipe_id INT UNSIGNED NULL,
  checklist_json TEXT NULL COMMENT 'Por ambiente: itens marcados',
  observacao TEXT NULL,
  assinatura_arquivo VARCHAR(255) NULL,
  assinatura_nome VARCHAR(120) NULL COMMENT 'Quem assinou pelo cliente',
  concluida_em DATETIME NULL COMMENT 'UTC',
  concluida_por INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_montagens_comp (compromisso_id),
  KEY idx_montagens_pedido (pedido_id),
  CONSTRAINT fk_montagens_comp FOREIGN KEY (compromisso_id) REFERENCES compromissos (id) ON DELETE CASCADE,
  CONSTRAINT fk_montagens_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos (id) ON DELETE SET NULL,
  CONSTRAINT fk_montagens_equipe FOREIGN KEY (equipe_id) REFERENCES equipes_montagem (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS montagem_fotos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  montagem_id INT UNSIGNED NOT NULL,
  momento VARCHAR(6) NOT NULL COMMENT 'antes ou depois',
  ambiente VARCHAR(80) NULL,
  arquivo VARCHAR(255) NOT NULL,
  tamanho INT UNSIGNED NOT NULL DEFAULT 0,
  criado_por INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_mont_fotos (montagem_id, momento),
  CONSTRAINT fk_mont_fotos_montagem FOREIGN KEY (montagem_id) REFERENCES montagens (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assistencia_custos (
  assistencia_id INT UNSIGNED NOT NULL,
  linha_id INT UNSIGNED NULL COMMENT 'Linha do produto (listas tipo linha)',
  mao_obra DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_pecas DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Peças + mão de obra (calculado no servidor)',
  atualizado_por INT UNSIGNED NULL,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (assistencia_id),
  KEY idx_assist_custos_linha (linha_id),
  CONSTRAINT fk_assist_custos_assist FOREIGN KEY (assistencia_id) REFERENCES assistencias (id) ON DELETE CASCADE,
  CONSTRAINT fk_assist_custos_linha FOREIGN KEY (linha_id) REFERENCES listas (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assistencia_pecas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  assistencia_id INT UNSIGNED NOT NULL,
  descricao VARCHAR(150) NOT NULL,
  quantidade DECIMAL(10,2) NOT NULL DEFAULT 1.00,
  custo_unitario DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (id),
  KEY idx_assist_pecas (assistencia_id),
  CONSTRAINT fk_assist_pecas_assist FOREIGN KEY (assistencia_id) REFERENCES assistencias (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Itens padrão do checklist da montagem (o gestor muda em Equipes de montagem)
INSERT INTO configuracoes (chave, valor) VALUES
  ('montagem_checklist_itens', '["Módulos nivelados e fixados","Portas e gavetas reguladas","Puxadores instalados","Acabamentos e rodapés colocados","Ambiente limpo, sem sobras"]')
ON DUPLICATE KEY UPDATE valor = valor;
