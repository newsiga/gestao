-- Helpdesk · migração 011 · só corrige o texto do parâmetro email_chamado_novo (Felipe, 18/12/2026):
-- o e-mail de chamado novo vai só para os administradores; os consultores são avisados nas telas.
-- Não muda nenhum valor. Rodar no phpMyAdmin, aba SQL, na homologação (hgnew010_helpdesk_hml) e na produção (hgnew010_helpdesk).
-- Quem instalar do zero, ou rodar a 010 depois deste commit, já recebe o texto certo e não precisa desta.

UPDATE parametros
   SET descricao = 'Avisar os administradores por e-mail quando entra chamado novo (os consultores são avisados nas telas)'
 WHERE chave = 'email_chamado_novo';
