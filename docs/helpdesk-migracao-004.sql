-- Helpdesk · migração 004 · fase 3 (e-mail). Só acrescenta; não apaga nada.
-- Rodar no phpMyAdmin, banco hgnew010_helpdesk, aba SQL.

-- Disparos de e-mail entram no histórico do chamado
ALTER TABLE chamado_historico
  MODIFY campo ENUM('status','responsavel','servico','categoria','urgencia','cobrar_cliente','apontamento','email') NOT NULL;

-- Fila de envio:
--   suspenso  = gerado com o envio desligado (EMAIL_MODO = 'desligado'); fica só para conferência, nunca é enviado
--   cancelado = descartado antes do envio (ex.: responsável trocado dentro do prazo de espera)
--   enviar_apos = espera antes do envio (e-mail de atribuição) e intervalo entre tentativas
--   anexos = ids da tabela anexos que vão junto (JSON)
ALTER TABLE fila_email
  MODIFY status ENUM('pendente','enviado','erro','suspenso','cancelado') NOT NULL DEFAULT 'pendente',
  ADD COLUMN acao_id INT NULL AFTER chamado_id,
  ADD COLUMN anexos TEXT NULL AFTER reply_to,
  ADD COLUMN enviar_apos DATETIME NULL AFTER anexos,
  ADD COLUMN para_original VARCHAR(500) NULL AFTER enviar_apos;

-- E-mails recebidos: identificador do Postmark (evita gravar duas vezes quando o
-- Postmark repete a entrega) e o anexo da revisão manual
ALTER TABLE emails_recebidos
  ADD COLUMN message_id VARCHAR(190) NULL AFTER id,
  ADD COLUMN acao_id INT NULL AFTER chamado_id,
  ADD UNIQUE KEY ux_emails_message (message_id);

ALTER TABLE emails_recebidos
  MODIFY status ENUM('processado','em_revisao','descartado','fechado_avisado','recebendo') NOT NULL;

-- Tokens de senha: 'senha' (esqueci a senha, 1 h) ou 'acesso' (primeiro acesso, 72 h)
ALTER TABLE senha_tokens
  ADD COLUMN tipo ENUM('senha','acesso') NOT NULL DEFAULT 'senha' AFTER usuario_id;

INSERT IGNORE INTO parametros (chave, valor, descricao) VALUES
('email_atribuicao_minutos', '5', 'Minutos de espera antes do e-mail "consultor responsável" (troca rápida não gera dois e-mails)');
