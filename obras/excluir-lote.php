<?php
/** Exclui um lote só se ele não tiver casas nem lançamentos. */
require_once __DIR__ . '/api.php';
exigir_post();

$id = post_int('id');
if (!$id) responder(['erro' => 'Lote inválido.'], 422);

try {
    $db = getDb();
    $st = $db->prepare('SELECT (SELECT COUNT(*) FROM casas WHERE lote_id = ?) + (SELECT COUNT(*) FROM lancamentos WHERE lote_id = ?) + (SELECT COUNT(*) FROM cotacoes WHERE lote_id = ?) AS total');
    $st->execute([$id, $id, $id]);
    if ((int) $st->fetch()['total'] > 0) {
        responder(['erro' => 'Este lote tem casas, lançamentos ou cotações. Exclua-os antes.'], 422);
    }
    $db->prepare('DELETE FROM lotes WHERE id = ?')->execute([$id]);
    responder(['sucesso' => true]);
} catch (Throwable $e) {
    falha($e, 'Falha ao excluir lote');
}
