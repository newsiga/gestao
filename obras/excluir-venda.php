<?php
/** Exclui uma negociação (cadastro errado). Desistência se registra pelo estágio "desistiu". */
require_once __DIR__ . '/api.php';
exigir_post();

$id = post_int('id');
if (!$id) responder(['erro' => 'Venda inválida.'], 422);

try {
    getDb()->prepare('DELETE FROM vendas WHERE id = ?')->execute([$id]);
    responder(['sucesso' => true]);
} catch (Throwable $e) {
    falha($e, 'Falha ao excluir venda');
}
