-- Helpdesk · migração 006 · aviso por e-mail ao responsável quando o cliente responde (HD-13). Só acrescenta; não apaga nada.
-- Rodar no phpMyAdmin, banco hgnew010_helpdesk, aba SQL, ANTES do git pull que traz o aviso.

-- Novo tipo na fila de envio: resposta_cliente (aviso ao responsável)
ALTER TABLE fila_email
  MODIFY tipo ENUM('registrado','atribuido','interacao','resolvido','fechado_aviso','acesso','senha','resposta_cliente') NOT NULL;

-- Liga e desliga o aviso (1 = liga)
INSERT IGNORE INTO parametros (chave, valor, descricao) VALUES
('email_resposta_cliente', '1', 'Avisar o responsável por e-mail quando o cliente responde (sem responsável: administradores)');
