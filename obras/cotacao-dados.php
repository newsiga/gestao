<?php
/** Tudo de uma cotação (GET id): cabeçalho, itens, lojas com anexos, preços e lançamentos gerados. */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/cotacao-comum.php';

try {
    $db = getDb();
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: null;
    $c = carregar_cotacao($db, $id);

    $st = $db->prepare('SELECT lo.nome AS lote_nome, ca.nome AS casa_nome FROM lotes lo LEFT JOIN casas ca ON ca.id = ? WHERE lo.id = ?');
    $st->execute([$c['casa_id'], $c['lote_id']]);
    $c += $st->fetch() ?: [];

    $st = $db->prepare('SELECT * FROM cotacao_itens WHERE cotacao_id = ? ORDER BY ordem, id');
    $st->execute([$id]);
    $itens = $st->fetchAll();

    $st = $db->prepare('
        SELECT l.*, f.nome AS fornecedor_nome
        FROM cotacao_lojas l JOIN fornecedores f ON f.id = l.fornecedor_id
        WHERE l.cotacao_id = ? ORDER BY l.id');
    $st->execute([$id]);
    $lojas = $st->fetchAll();

    $st = $db->prepare('
        SELECT p.loja_id, p.item_id, p.preco_unitario
        FROM cotacao_precos p JOIN cotacao_lojas l ON l.id = p.loja_id
        WHERE l.cotacao_id = ?');
    $st->execute([$id]);
    $precos = $st->fetchAll();

    $st = $db->prepare('
        SELECT a.id, a.loja_id, a.nome_original, a.tipo, a.tamanho
        FROM cotacao_anexos a JOIN cotacao_lojas l ON l.id = a.loja_id
        WHERE l.cotacao_id = ? ORDER BY a.id');
    $st->execute([$id]);
    $anexos = $st->fetchAll();

    $st = $db->prepare('
        SELECT l.id, l.data, l.descricao, l.valor_total, l.status, f.nome AS fornecedor
        FROM lancamentos l LEFT JOIN fornecedores f ON f.id = l.fornecedor_id
        WHERE l.cotacao_id = ? ORDER BY l.id');
    $st->execute([$id]);
    $lancamentos = $st->fetchAll();

    responder([
        'sucesso' => true,
        'cotacao' => $c,
        'itens' => $itens,
        'lojas' => $lojas,
        'precos' => $precos,
        'anexos' => $anexos,
        'lancamentos' => $lancamentos,
    ]);
} catch (Throwable $e) {
    falha($e, 'Falha ao carregar a cotação');
}
