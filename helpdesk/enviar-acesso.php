<?php
/**
 * Administrador envia ao usuário o link de primeiro acesso (cria a senha, vale 72 h).
 * POST: usuario_id. Também serve para reenviar a quem perdeu o primeiro e-mail.
 */
$PERFIL_API = 'admin';
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/senha-tokens.php';
exigir_post();

$id = post_int('usuario_id');
$db = getDb();
$st = $db->prepare("SELECT id, nome, email, status, tipo FROM usuarios WHERE id = ?");
$st->execute([$id]);
$usuario = $st->fetch();
if (!$usuario) responder(['erro' => 'Usuário não encontrado.'], 404);
if ($usuario['status'] !== 'ativo') responder(['erro' => 'Usuário bloqueado: desbloqueie antes de enviar o acesso.'], 422);

try {
    $db->beginTransaction();
    criar_link_senha($db, $usuario, 'acesso');
    $db->commit();
    $modo = email_modo();
    responder(['sucesso' => true, 'modo' => $modo,
               'mensagem' => $modo === 'desligado'
                   ? 'Link gerado, mas o envio de e-mail está desligado: o e-mail ficou só para conferência em E-mails › Enviados.'
                   : 'Link de acesso na fila de envio para ' . $usuario['email'] . ($modo === 'teste' ? ' (modo teste: vai para o e-mail de teste).' : '.')]);
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao gerar o link de acesso');
}
