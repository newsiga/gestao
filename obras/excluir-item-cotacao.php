<?php
/** Exclui um item da cotação (os preços dele saem junto). */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/cotacao-comum.php';
exigir_post();

try {
    $db = getDb();
    $id = post_int('id');
    exigir_aberta(cotacao_de($db, 'cotacao_itens', $id));
    $db->prepare('DELETE FROM cotacao_itens WHERE id = ?')->execute([$id]);
    responder(['sucesso' => true]);
} catch (Throwable $e) {
    falha($e, 'Falha ao excluir o item');
}
