-- Helpdesk · migração 008 · assinatura de cada pessoa da equipe nas respostas aos clientes (pedido do Felipe, 16/12/2026).
-- Só acrescenta; não apaga nada. Rodar no phpMyAdmin, aba SQL, ANTES do git pull que traz a assinatura:
-- primeiro no banco hgnew010_helpdesk_hml (homologação), depois no hgnew010_helpdesk (produção).

ALTER TABLE usuarios ADD COLUMN assinatura TEXT NULL AFTER crm_fornecedor_id;
