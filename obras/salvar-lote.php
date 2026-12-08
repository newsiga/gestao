<?php
/** Cria (sem id) ou altera (com id) um lote. */
require_once __DIR__ . '/api.php';
exigir_post();

$id = post_int('id');
$nome = post_texto('nome');
$endereco = post_texto('endereco');
$observacao = post_texto('observacao');

if ($nome === null) responder(['erro' => 'Nome do lote é obrigatório.'], 422);

try {
    $db = getDb();
    if ($id) {
        $db->prepare('UPDATE lotes SET nome = ?, endereco = ?, observacao = ? WHERE id = ?')
           ->execute([$nome, $endereco, $observacao, $id]);
    } else {
        $db->prepare('INSERT INTO lotes (nome, endereco, observacao) VALUES (?, ?, ?)')
           ->execute([$nome, $endereco, $observacao]);
        $id = (int) $db->lastInsertId();
    }
    responder(['sucesso' => true, 'id' => $id]);
} catch (Throwable $e) {
    falha($e, 'Falha ao gravar lote');
}
