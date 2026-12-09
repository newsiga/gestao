<?php
/** Cria (sem id, com cotacao_id) ou altera (com id) um item da cotação. */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/cotacao-comum.php';
exigir_post();

$id = post_int('id');
$descricao = post_texto('descricao');
$quantidade = post_decimal('quantidade') ?? 1.0;
$unidade = post_texto('unidade');

$erros = [];
if ($descricao === null) $erros[] = 'Descreva o item.';
if ($quantidade <= 0) $erros[] = 'Quantidade precisa ser maior que zero.';
if ($erros) responder(['erro' => 'Dados inválidos', 'detalhes' => $erros], 422);

try {
    $db = getDb();
    $c = $id ? cotacao_de($db, 'cotacao_itens', $id) : carregar_cotacao($db, post_int('cotacao_id'));
    exigir_aberta($c);

    if ($id) {
        $db->prepare('UPDATE cotacao_itens SET descricao=?, quantidade=?, unidade=? WHERE id=?')
           ->execute([$descricao, $quantidade, $unidade, $id]);
    } else {
        $st = $db->prepare('SELECT COALESCE(MAX(ordem), 0) + 1 FROM cotacao_itens WHERE cotacao_id = ?');
        $st->execute([$c['id']]);
        $db->prepare('INSERT INTO cotacao_itens (cotacao_id, descricao, quantidade, unidade, ordem) VALUES (?,?,?,?,?)')
           ->execute([$c['id'], $descricao, $quantidade, $unidade, (int) $st->fetchColumn()]);
        $id = (int) $db->lastInsertId();
    }
    responder(['sucesso' => true, 'id' => $id]);
} catch (Throwable $e) {
    falha($e, 'Falha ao gravar o item');
}
