-- Helpdesk · migração 010 · aviso por e-mail aos administradores quando entra chamado novo (pedido do Felipe, 18/12/2026).
-- Só acrescenta; não apaga nada. Rodar no phpMyAdmin, aba SQL, ANTES do git pull que traz o aviso:
-- primeiro no banco hgnew010_helpdesk_hml (homologação), depois no hgnew010_helpdesk (produção).

-- Novo tipo na fila de envio: chamado_novo (aviso aos administradores)
ALTER TABLE fila_email
  MODIFY tipo ENUM('registrado','atribuido','interacao','resolvido','fechado_aviso','acesso','senha','resposta_cliente','chamado_novo') NOT NULL;

-- Liga e desliga o aviso (1 = liga)
INSERT IGNORE INTO parametros (chave, valor, descricao) VALUES
('email_chamado_novo', '1', 'Avisar os administradores por e-mail quando entra chamado novo (os consultores são avisados nas telas)');
