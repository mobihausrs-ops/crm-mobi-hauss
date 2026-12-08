-- 012_compromisso_motivo.sql
-- Ajuste da Etapa 9 (decisão da usuária): venda desfeita cancela os compromissos futuros ligados ao pedido.
-- O motivo do cancelamento fica numa coluna própria (a observação do compromisso é texto livre da equipe e é
-- regravada ao editar; misturar o motivo nela apagaria ou duplicaria o texto). Cancelamento manual pela agenda
-- deixa o motivo vazio; voltar o compromisso para agendado limpa o motivo.
-- Nenhuma migration antiga foi alterada.
ALTER TABLE compromissos
  ADD COLUMN IF NOT EXISTS status_motivo VARCHAR(255) NULL COMMENT 'Por que o sistema mudou o status (ex.: venda desfeita)' AFTER status_por;
