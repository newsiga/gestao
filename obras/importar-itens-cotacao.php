<?php
/**
 * Inclui vários itens de uma vez (lista colada do WhatsApp, já separada
 * na tela). POST: cotacao_id, itens = JSON [{descricao, quantidade, unidade}].
 */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/cotacao-comum.php';
exigir_post();

$itens = [];
foreach (post_json('itens') as $i) {
    $descricao = trim((string) ($i['descricao'] ?? ''));
    if ($descricao === '') continue;
    $qtd = decimal_de($i['quantidade'] ?? null);
    $unidade = trim((string) ($i['unidade'] ?? ''));
    $itens[] = [mb_substr($descricao, 0, 255), $qtd && $qtd > 0 ? $qtd : 1.0, $unidade === '' ? null : mb_substr($unidade, 0, 20)];
}
if (!$itens) responder(['erro' => 'Nenhum item na lista.'], 422);

try {
    $db = getDb();
    $c = carregar_cotacao($db, post_int('cotacao_id'));
    exigir_aberta($c);

    $st = $db->prepare('SELECT COALESCE(MAX(ordem), 0) FROM cotacao_itens WHERE cotacao_id = ?');
    $st->execute([$c['id']]);
    $ordem = (int) $st->fetchColumn();

    $db->beginTransaction();
    $ins = $db->prepare('INSERT INTO cotacao_itens (cotacao_id, descricao, quantidade, unidade, ordem) VALUES (?,?,?,?,?)');
    foreach ($itens as [$descricao, $qtd, $unidade]) {
        $ins->execute([$c['id'], $descricao, $qtd, $unidade, ++$ordem]);
    }
    $db->commit();
    responder(['sucesso' => true, 'incluidos' => count($itens)]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao incluir os itens');
}
