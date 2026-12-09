<?php
/**
 * Fecha a cotação: cria um lançamento "a pagar" por loja vencedora
 * (itens escolhidos dela + frete), categoria Material, no lote/casa e
 * etapa da cotação, ligado a ela por cotacao_id. POST: cotacao_id, data.
 */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/cotacao-comum.php';
exigir_post();

$data = post_data('data') ?? date('Y-m-d');

try {
    $db = getDb();
    $c = carregar_cotacao($db, post_int('cotacao_id'));
    exigir_aberta($c);

    $st = $db->prepare('
        SELECT l.id AS loja_id, l.fornecedor_id, l.frete, l.forma_pagamento,
               COUNT(*) AS qtd_itens, SUM(ROUND(i.quantidade * p.preco_unitario, 2)) AS itens_total
        FROM cotacao_itens i
        JOIN cotacao_lojas l ON l.id = i.loja_vencedora_id
        JOIN cotacao_precos p ON p.loja_id = l.id AND p.item_id = i.id
        WHERE i.cotacao_id = ?
        GROUP BY l.id, l.fornecedor_id, l.frete, l.forma_pagamento');
    $st->execute([$c['id']]);
    $porLoja = $st->fetchAll();
    if (!$porLoja) responder(['erro' => 'Escolha de qual loja comprar pelo menos um item antes de fechar.'], 422);

    $db->beginTransaction();
    $ins = $db->prepare("
        INSERT INTO lancamentos (data, lote_id, casa_id, fornecedor_id, categoria, etapa, descricao, valor_total, status, forma_pagamento, lancado_por, cotacao_id)
        VALUES (?, ?, ?, ?, 'material', ?, ?, ?, 'a_pagar', ?, ?, ?)");
    $criados = 0;
    foreach ($porLoja as $l) {
        $frete = (float) $l['frete'];
        $total = round((float) $l['itens_total'] + $frete, 2);
        $descricao = mb_substr('Cotação: ' . $c['nome'] . ' (' . $l['qtd_itens'] . ' ' . ($l['qtd_itens'] == 1 ? 'item' : 'itens') . ($frete > 0 ? ' + frete' : '') . ')', 0, 255);
        $ins->execute([$data, $c['lote_id'], $c['casa_id'], $l['fornecedor_id'], $c['etapa'], $descricao, $total, $l['forma_pagamento'], usuario_atual(), $c['id']]);
        $criados++;
    }
    $db->prepare("UPDATE cotacoes SET status = 'fechada', fechada_em = ? WHERE id = ?")->execute([$data, $c['id']]);
    $db->commit();

    responder(['sucesso' => true, 'lancamentos' => $criados]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao fechar a cotação');
}
