<?php
/** Exclui um lançamento (correção de digitação), com os comprovantes dele. */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/anexos.php';
exigir_post();

$id = post_int('id');
if (!$id) responder(['erro' => 'Lançamento inválido.'], 422);

try {
    $db = getDb();
    apagar_arquivos_do_lancamento($db, $id);
    $db->prepare('DELETE FROM lancamentos WHERE id = ?')->execute([$id]);
    responder(['sucesso' => true]);
} catch (Throwable $e) {
    falha($e, 'Falha ao excluir lançamento');
}
