<?php
/** Exclui um lançamento (correção de digitação). */
require_once __DIR__ . '/api.php';
exigir_post();

$id = post_int('id');
if (!$id) responder(['erro' => 'Lançamento inválido.'], 422);

try {
    getDb()->prepare('DELETE FROM lancamentos WHERE id = ?')->execute([$id]);
    responder(['sucesso' => true]);
} catch (Throwable $e) {
    falha($e, 'Falha ao excluir lançamento');
}
