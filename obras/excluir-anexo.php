<?php
/** Exclui um comprovante (linha e arquivo). */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/anexos.php';
exigir_post();

$id = post_int('id');
if (!$id) responder(['erro' => 'Comprovante inválido.'], 422);

try {
    $db = getDb();
    $st = $db->prepare('SELECT arquivo FROM anexos WHERE id = ?');
    $st->execute([$id]);
    $arquivo = $st->fetchColumn();
    if ($arquivo === false) responder(['erro' => 'Comprovante não encontrado.'], 404);

    $db->prepare('DELETE FROM anexos WHERE id = ?')->execute([$id]);
    $caminho = caminho_anexo($arquivo);
    if (is_file($caminho)) unlink($caminho);

    responder(['sucesso' => true]);
} catch (Throwable $e) {
    falha($e, 'Falha ao excluir comprovante');
}
