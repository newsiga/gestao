-- Helpdesk, migração 002 (fase 2, 12/2026): o histórico do chamado passa a
-- registrar a inclusão e a exclusão de apontamentos de horas.
-- Só acrescenta um valor à lista: não apaga nem altera dados existentes.
-- Rodar uma vez no phpMyAdmin, banco hgnew010_helpdesk, aba SQL.

ALTER TABLE chamado_historico
    MODIFY campo ENUM('status','responsavel','servico','categoria','urgencia','cobrar_cliente','apontamento') NOT NULL;
