-- Migração 009 (16/12/2026): data do último chamado aberto pelo cliente (HD-06).
-- Preenchida pelo migrar-movidesk.php --ultimos-chamados (chamados do Movidesk dos últimos 6 meses);
-- a tela junta com os chamados abertos no próprio helpdesk. Serve para escolher a quem mandar o acesso.
-- Rodar primeiro no hgnew010_helpdesk_hml e depois no hgnew010_helpdesk, antes do deploy.
ALTER TABLE usuarios ADD COLUMN ultimo_chamado_em DATE NULL AFTER ultimo_login_em;
