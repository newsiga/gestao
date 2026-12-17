<?php
/**
 * Modelo do config-helpdesk.php. O arquivo real fica SÓ no servidor, em
 * ~/repos/gestao/config-helpdesk.php (um nível acima de helpdesk/), e
 * precisa estar no .gitignore ANTES de ser criado. Valores fictícios.
 */

// Banco do helpdesk
define('DB_HOST', 'localhost');
define('DB_NAME', 'hgnew010_helpdesk');
define('DB_USER', 'hgnew010_helpdesk');
define('DB_PASS', 'troque-esta-senha');

// Banco do CRM, usuário SÓ DE LEITURA (clientes, contratos, fornecedores)
define('CRM_DB_NAME', 'hgnew010_crm');
define('CRM_DB_USER', 'hgnew010_crm_leitura');
define('CRM_DB_PASS', 'troque-esta-senha');

// E-mail (fase 3). EMAIL_MODO:
//   'desligado' = nada é enviado; os e-mails ficam em E-mails › Enviados só para conferência (padrão)
//   'teste'     = TODOS os e-mails vão para EMAIL_TESTE_PARA; nenhum cliente recebe nada
//   'producao'  = envia para os destinatários reais
define('EMAIL_MODO', 'desligado');
define('EMAIL_TESTE_PARA', 'seu-email-de-teste@exemplo.com');
// Postmark: Server API token (Servers › <servidor> › API Tokens)
define('POSTMARK_SERVER_TOKEN', 'troque-este-token');
// Mesmo remetente do Movidesk. Não precisa existir como caixa: as respostas vão para o Reply-To do chamado.
// Vale criar como redirecionamento, para quem escrever direto para ele.
define('EMAIL_REMETENTE', 'Newsiga Atendimento <atendimento@newsiga.com.br>');
// Domínio das respostas (chamado-<id>-<código>@domínio). O MX dele aponta para inbound.postmarkapp.com
define('EMAIL_DOMINIO_RESPOSTA', 'helpdesk.newsiga.com.br');
// Senha do webhook de entrada. URL no Postmark: https://helpdesk.newsiga.com.br/webhook-email.php?chave=<WEBHOOK_SENHA>
// Gerar: php -r 'echo bin2hex(random_bytes(20)), PHP_EOL;'
define('WEBHOOK_USUARIO', 'postmark');
define('WEBHOOK_SENHA', 'troque-esta-senha');

// Anexos (fora da pasta pública)
define('ANEXOS_DIR', '/home/hgnew010/helpdesk-anexos');

// URL pública, usada nos links dos e-mails
define('BASE_URL', 'https://helpdesk.newsiga.com.br');

// Chave dos Acessos dos clientes (senhas e observações criptografadas no banco).
// Gerar UMA vez no Terminal do servidor:  php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
// Guardar uma cópia fora do servidor (cofre de senhas). Sem ela, as senhas gravadas não podem ser lidas.
// Nunca trocar depois que houver acessos gravados.
define('ACESSOS_CHAVE', 'cole-aqui-a-chave-gerada');

// Chave da consulta de horas do CRM (horas-crm.php, HD-02). A mesma vai no config-crm.php,
// junto com define('HELPDESK_URL', 'https://helpdesk.newsiga.com.br').
define('HELPDESK_CRM_CHAVE', 'troque-esta-chave');
