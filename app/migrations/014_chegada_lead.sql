-- 014_chegada_lead.sql
-- Lote 1 (v1.1.0, chegada do lead e atendimento). Só acrescenta: nenhuma tabela, coluna ou dado é apagado ou renomeado.
-- 1.4 Checklist de qualificação: itens marcados ficam na oportunidade (JSON com os textos dos itens marcados).
-- 1.5 Etapa "Visita ao showroom" no funil Planejados, logo depois da 1ª etapa que marca qualificado (antes da
--     medição). As etapas seguintes do funil sobem uma posição na ordem; nenhum lead muda de etapa.
--     A etapa fica marcada (marca_visita = 1) para o indicador "lead → visita" não depender do nome.
-- Compatível com MySQL 8 e MariaDB 10.6+: cada coluna é conferida em information_schema antes do ALTER.
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE oportunidades ADD COLUMN qualificacao_json TEXT NULL COMMENT ''Itens do checklist de qualificação marcados (JSON)''', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'oportunidades' AND COLUMN_NAME = 'qualificacao_json');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE oportunidades ADD COLUMN qualificacao_em DATETIME NULL COMMENT ''Quando o checklist foi completado (UTC)''', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'oportunidades' AND COLUMN_NAME = 'qualificacao_em');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE etapas ADD COLUMN marca_visita TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''Etapa de visita ao showroom (indicador lead → visita)''', 'DO 0') FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'etapas' AND COLUMN_NAME = 'marca_visita');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @funil = (SELECT id FROM funis WHERE nome = 'Planejados' ORDER BY id LIMIT 1);
SET @existe = (SELECT COUNT(*) FROM etapas WHERE funil_id = @funil AND (nome = 'Visita ao showroom' OR marca_visita = 1));
SET @ordemQual = (SELECT MIN(ordem) FROM etapas WHERE funil_id = @funil AND marca_qualificado = 1 AND tipo = 'aberta');
UPDATE etapas SET ordem = ordem + 1 WHERE funil_id = @funil AND @existe = 0 AND @ordemQual IS NOT NULL AND ordem > @ordemQual;
INSERT INTO etapas (funil_id, nome, ordem, tipo, cor, probabilidade, exige_valor_orcamento, exige_motivo, marca_qualificado, ativa, marca_visita)
SELECT @funil, 'Visita ao showroom', @ordemQual + 1, 'aberta', '#20c997', 0, 0, 0, 0, 1, 1
FROM DUAL WHERE @funil IS NOT NULL AND @existe = 0 AND @ordemQual IS NOT NULL;
