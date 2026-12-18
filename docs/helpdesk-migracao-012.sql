-- Helpdesk · migração 012 · e-mails em cópia automática da empresa (Armando/Becker, 18/12/2026).
-- Quem estiver aqui entra em cópia em todo ticket novo da empresa (ex.: o TI do cliente).
-- Rodar no phpMyAdmin, aba SQL, na homologação (hgnew010_helpdesk_hml) e na produção (hgnew010_helpdesk).

ALTER TABLE empresas ADD COLUMN emails_copia VARCHAR(1000) NULL AFTER movidesk_id;
