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

// Postmark
define('POSTMARK_SERVER_TOKEN', 'troque-este-token');
define('EMAIL_REMETENTE', 'Newsiga Suporte <suporte@newsiga.com.br>');
define('EMAIL_DOMINIO_RESPOSTA', 'helpdesk.newsiga.com.br'); // definido na fase 3
// Usuário e senha que o Postmark usa para chamar o webhook de entrada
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
