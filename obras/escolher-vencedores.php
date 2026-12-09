<?php
/**
 * Grava de qual loja cada item será comprado. POST: cotacao_id,
 * vencedores = JSON {item_id: loja_id ou null}. A loja precisa ter
 * preço para o item.
 */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/cotacao-comum.php';
exigir_post();

try {
    $db = getDb();
    $c = carregar_cotacao($db, post_int('cotacao_id'));
    exigir_aberta($c);

    $st = $db->prepare('SELECT p.item_id, p.loja_id FROM cotacao_precos p JOIN cotacao_lojas l ON l.id = p.loja_id WHERE l.cotacao_id = ?');
    $st->execute([$c['id']]);
    $temPreco = [];
    foreach ($st as $r) $temPreco[$r['item_id'] . ':' . $r['loja_id']] = true;

    $st = $db->prepare('SELECT id FROM cotacao_itens WHERE cotacao_id = ?');
    $st->execute([$c['id']]);
    $itens = array_flip($st->fetchAll(PDO::FETCH_COLUMN));

    $db->beginTransaction();
    $up = $db->prepare('UPDATE cotacao_itens SET loja_vencedora_id = ? WHERE id = ?');
    foreach (post_json('vencedores') as $itemId => $lojaId) {
        $itemId = (int) $itemId;
        if (!isset($itens[$itemId])) continue;
        $lojaId = $lojaId ? (int) $lojaId : null;
        if ($lojaId && empty($temPreco["$itemId:$lojaId"])) continue;
        $up->execute([$lojaId, $itemId]);
    }
    $db->commit();
    responder(['sucesso' => true]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao gravar a escolha');
}
