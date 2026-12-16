-- Helpdesk · migração 007 · tipo de hora automático pela grade de horários (HD-05). Só acrescenta; não apaga nada.
-- Rodar no phpMyAdmin, banco hgnew010_helpdesk, aba SQL, ANTES do git pull que traz o tipo automático.

-- Grade de cada tipo: dias da semana (1 = segunda ... 7 = domingo) e faixa de horário.
-- O fim é exclusivo: 08:00 às 18:00 vale até 17:59. O tipo padrão cobre todo horário fora das grades.
ALTER TABLE tipos_hora
  ADD COLUMN dias VARCHAR(7) NULL,
  ADD COLUMN hora_inicio TIME NULL,
  ADD COLUMN hora_fim TIME NULL,
  ADD COLUMN padrao TINYINT(1) NOT NULL DEFAULT 0;

-- Grade copiada do Movidesk (docs/helpdesk.md, "Grade de horários")
UPDATE tipos_hora SET dias = '12345', hora_inicio = '07:00', hora_fim = '23:59' WHERE nome = 'Horário Comercial';
UPDATE tipos_hora SET dias = '6',     hora_inicio = '08:00', hora_fim = '18:00' WHERE nome = 'Sábados';
UPDATE tipos_hora SET dias = '7',     hora_inicio = '08:00', hora_fim = '22:00' WHERE nome = 'Domingos e Feriados';
UPDATE tipos_hora SET padrao = 1 WHERE nome = 'Hora Normal';

-- Conferência: devem aparecer os quatro tipos com a grade acima e Hora Normal como padrão
SELECT id, nome, ativo, dias, hora_inicio, hora_fim, padrao FROM tipos_hora ORDER BY id;
