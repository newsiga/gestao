<?php
/** Exclui a foto ou PDF de um orçamento (linha e arquivo). */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/anexos.php';
exigir_post();

$id = post_int('id');
if (!$id) responder(['erro' => 'Arquivo inválido.'], 422);

try {
    $db = getDb();
    $st = $db->prepare('SELECT arquivo FROM cotacao_anexos WHERE id = ?');
    $st->execute([$id]);
    $arquivo = $st->fetchColumn();
    if ($arquivo === false) responder(['erro' => 'Arquivo não encontrado.'], 404);

    $db->prepare('DELETE FROM cotacao_anexos WHERE id = ?')->execute([$id]);
    $caminho = caminho_anexo($arquivo);
    if (is_file($caminho)) unlink($caminho);

    responder(['sucesso' => true]);
} catch (Throwable $e) {
    falha($e, 'Falha ao excluir o arquivo');
}
