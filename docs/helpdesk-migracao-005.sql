-- Helpdesk · migração 005 · aviso de resposta do cliente. Só acrescenta; não apaga nada.
-- Rodar no phpMyAdmin, banco hgnew010_helpdesk, aba SQL.

-- Quando o cliente respondeu (portal, e-mail ou "Não concordo") e o responsável ainda não abriu
-- o ticket. Preenchido na resposta; limpo quando o responsável (ou qualquer um da equipe, se
-- o ticket não tiver responsável) abre o ticket. Destaca o ticket nas listas e toca o aviso sonoro.
ALTER TABLE chamados
  ADD COLUMN cliente_respondeu_em DATETIME NULL AFTER ultima_acao_em,
  ADD KEY ix_chamados_respondeu (cliente_respondeu_em);
