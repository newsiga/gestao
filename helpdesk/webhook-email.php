<?php
/**
 * Webhook de entrada do Postmark: cada resposta de cliente chega aqui em JSON.
 * URL a cadastrar no Postmark (Inbound › Webhook):
 *   https://helpdesk.newsiga.com.br/webhook-email.php?chave=<WEBHOOK_SENHA>
 * (também aceita autenticação básica com WEBHOOK_USUARIO / WEBHOOK_SENHA, se o servidor repassar o cabeçalho).
 *
 * Todo e-mail fica guardado em emails_recebidos, gravado no chamado ou não.
 * Responde 200 depois de guardar (o Postmark não repete); 500 só se nem guardar
 * conseguiu (o Postmark tenta de novo). O mesmo MessageID não é gravado duas vezes.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/comum.php';
require_once __DIR__ . '/email-entrada.php';

header('Content-Type: text/plain; charset=utf-8');

function sair(int $http, string $msg): void
{
    http_response_code($http);
    exit($msg);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sair(405, 'Método não permitido');

$senha = defined('WEBHOOK_SENHA') ? (string) WEBHOOK_SENHA : '';
if ($senha === '' || strpos($senha, 'troque') === 0) sair(503, 'Webhook não configurado');
$chave = (string) ($_GET['chave'] ?? '');
$basicoOk = isset($_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'])
    && hash_equals((string) WEBHOOK_USUARIO, (string) $_SERVER['PHP_AUTH_USER'])
    && hash_equals($senha, (string) $_SERVER['PHP_AUTH_PW']);
if (!$basicoOk && !hash_equals($senha, $chave)) sair(401, 'Não autorizado');

$bruto = (string) file_get_contents('php://input');
$p = json_decode($bruto, true);
if (!is_array($p)) sair(400, 'JSON inválido');

$db = getDb();
$messageId = mb_substr((string) ($p['MessageID'] ?? ''), 0, 190) ?: null;

if ($messageId) {
    $st = $db->prepare('SELECT id FROM emails_recebidos WHERE message_id = ?');
    $st->execute([$messageId]);
    if ($st->fetchColumn()) sair(200, 'Já recebido');
}

// 1. Guardar o e-mail como chegou (se for grande demais para o banco, guarda sem o conteúdo dos anexos)
$destinos = entrada_destinos($p);
$valores = [$messageId, entrada_remetente($p) ?: '?', mb_substr(implode(', ', $destinos), 0, 190) ?: '?',
            mb_substr((string) ($p['Subject'] ?? ''), 0, 255), entrada_texto($p)];
try {
    $db->prepare("INSERT INTO emails_recebidos (message_id, remetente, destinatario, assunto, texto_resposta, conteudo_bruto, status)
                  VALUES (?,?,?,?,?,?,'recebendo')")->execute(array_merge($valores, [$bruto]));
} catch (Throwable $e) {
    try {
        $leve = $p;
        foreach (($leve['Attachments'] ?? []) as $i => $a) $leve['Attachments'][$i]['Content'] = '';
        $db->prepare("INSERT INTO emails_recebidos (message_id, remetente, destinatario, assunto, texto_resposta, conteudo_bruto, status, motivo)
                      VALUES (?,?,?,?,?,?,'recebendo','Anexos grandes demais para guardar')")
           ->execute(array_merge($valores, [json_encode($leve, JSON_UNESCAPED_UNICODE)]));
        $p = $leve;
    } catch (Throwable $e2) {
        error_log('[helpdesk] webhook: falha ao guardar e-mail: ' . $e2->getMessage());
        sair(500, 'Falha ao guardar');
    }
}
$emailId = (int) $db->lastInsertId();

// 2. Tratar: gravar no chamado, mandar para revisão ou descartar
try {
    $db->beginTransaction();
    [$status, $motivo, $chamadoId, $acaoId] = processar_entrada($db, $p, $emailId);
    $db->prepare('UPDATE emails_recebidos SET status = ?, motivo = COALESCE(?, motivo), chamado_id = ?, acao_id = ? WHERE id = ?')
       ->execute([$status, $motivo, $chamadoId, $acaoId, $emailId]);
    if ($status !== 'em_revisao') aliviar_email_guardado($db, $emailId);
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('[helpdesk] webhook: falha ao tratar e-mail #' . $emailId . ': ' . $e->getMessage());
    $db->prepare("UPDATE emails_recebidos SET status = 'em_revisao', motivo = ? WHERE id = ?")
       ->execute([mb_substr('Erro ao gravar: ' . $e->getMessage(), 0, 100), $emailId]);
}
sair(200, 'OK');
