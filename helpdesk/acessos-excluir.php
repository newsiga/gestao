<?php
/** Exclui um acesso (POST, só admin: id). O registro da exclusão fica no log. */
$PERFIL_API = 'admin';
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/acessos-comum.php';
exigir_post();

try {
    $db = getDb();
    $db->beginTransaction();
    $a = ($id = post_int('id')) ? carregar_acesso($db, $id) : null;
    if (!$a) { $db->rollBack(); responder(['erro' => 'Acesso não encontrado.'], 404); }
    $db->prepare('DELETE FROM acessos WHERE id = ?')->execute([$a['id']]);
    registrar_acesso_log($db, (int) $a['id'], (int) $a['empresa_id'], 'excluir', $a['titulo']);
    $db->commit();
    responder(['sucesso' => true]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao excluir o acesso');
}
