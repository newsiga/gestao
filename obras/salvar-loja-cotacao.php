<?php
/**
 * Cria (sem id, com cotacao_id) ou altera (com id) a proposta de uma loja:
 * fornecedor, frete, prazo, forma de pagamento e os preços unitários.
 * precos = JSON {item_id: preço}; vazio = a loja não tem o item.
 */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/cotacao-comum.php';
exigir_post();

$id = post_int('id');
$fornecedorId = post_int('fornecedor_id');
$frete = post_decimal('frete') ?? 0.0;
if (!$fornecedorId) responder(['erro' => 'Escolha a loja (fornecedor).'], 422);
if ($frete < 0) responder(['erro' => 'Frete não pode ser negativo.'], 422);

try {
    $db = getDb();
    $c = $id ? cotacao_de($db, 'cotacao_lojas', $id) : carregar_cotacao($db, post_int('cotacao_id'));
    exigir_aberta($c);

    $st = $db->prepare('SELECT id FROM cotacao_lojas WHERE cotacao_id = ? AND fornecedor_id = ? AND id <> ?');
    $st->execute([$c['id'], $fornecedorId, $id ?? 0]);
    if ($st->fetch()) responder(['erro' => 'Essa loja já está nesta cotação.'], 422);

    $st = $db->prepare('SELECT id FROM cotacao_itens WHERE cotacao_id = ?');
    $st->execute([$c['id']]);
    $itensDaCotacao = array_flip($st->fetchAll(PDO::FETCH_COLUMN));

    $precos = [];
    foreach (post_json('precos') as $itemId => $valor) {
        $preco = decimal_de($valor);
        if (isset($itensDaCotacao[(int) $itemId]) && $preco !== null && $preco > 0) {
            $precos[(int) $itemId] = $preco;
        }
    }

    $campos = [$fornecedorId, $frete, post_texto('prazo'), post_texto('forma_pagamento'), post_texto('observacao')];
    $db->beginTransaction();
    if ($id) {
        $campos[] = $id;
        $db->prepare('UPDATE cotacao_lojas SET fornecedor_id=?, frete=?, prazo=?, forma_pagamento=?, observacao=? WHERE id=?')->execute($campos);
        $db->prepare('DELETE FROM cotacao_precos WHERE loja_id = ?')->execute([$id]);
    } else {
        array_unshift($campos, $c['id']);
        $db->prepare('INSERT INTO cotacao_lojas (cotacao_id, fornecedor_id, frete, prazo, forma_pagamento, observacao) VALUES (?,?,?,?,?,?)')->execute($campos);
        $id = (int) $db->lastInsertId();
    }
    $ins = $db->prepare('INSERT INTO cotacao_precos (loja_id, item_id, preco_unitario) VALUES (?,?,?)');
    foreach ($precos as $itemId => $preco) $ins->execute([$id, $itemId, $preco]);

    // Item que tinha esta loja como vencedora e agora ficou sem preço dela perde a escolha
    $db->prepare('
        UPDATE cotacao_itens i SET i.loja_vencedora_id = NULL
        WHERE i.loja_vencedora_id = ?
          AND NOT EXISTS (SELECT 1 FROM cotacao_precos p WHERE p.loja_id = i.loja_vencedora_id AND p.item_id = i.id)
    ')->execute([$id]);
    $db->commit();

    responder(['sucesso' => true, 'id' => $id]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao gravar a loja');
}
