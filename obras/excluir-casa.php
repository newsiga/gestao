<?php
/** Exclui uma casa só se ela não tiver lançamentos nem vendas. */
require_once __DIR__ . '/api.php';
exigir_post();

$id = post_int('id');
if (!$id) responder(['erro' => 'Casa inválida.'], 422);

try {
    $db = getDb();
    $st = $db->prepare('SELECT (SELECT COUNT(*) FROM lancamentos WHERE casa_id = ?) + (SELECT COUNT(*) FROM vendas WHERE casa_id = ?) + (SELECT COUNT(*) FROM cotacoes WHERE casa_id = ?) AS total');
    $st->execute([$id, $id, $id]);
    if ((int) $st->fetch()['total'] > 0) {
        responder(['erro' => 'Esta casa tem lançamentos, vendas ou cotações. Não pode ser excluída.'], 422);
    }
    $db->prepare('DELETE FROM casas WHERE id = ?')->execute([$id]);
    responder(['sucesso' => true]);
} catch (Throwable $e) {
    falha($e, 'Falha ao excluir casa');
}
