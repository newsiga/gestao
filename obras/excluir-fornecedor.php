<?php
/** Exclui um fornecedor só se não tiver lançamentos; com histórico, use "inativo". */
require_once __DIR__ . '/api.php';
exigir_post();

$id = post_int('id');
if (!$id) responder(['erro' => 'Fornecedor inválido.'], 422);

try {
    $db = getDb();
    $st = $db->prepare('SELECT COUNT(*) AS total FROM lancamentos WHERE fornecedor_id = ?');
    $st->execute([$id]);
    if ((int) $st->fetch()['total'] > 0) {
        responder(['erro' => 'Este fornecedor tem lançamentos. Marque como inativo em vez de excluir.'], 422);
    }
    $st = $db->prepare('SELECT COUNT(*) FROM cotacao_lojas WHERE fornecedor_id = ?');
    $st->execute([$id]);
    if ((int) $st->fetchColumn() > 0) {
        responder(['erro' => 'Este fornecedor está em cotações. Marque como inativo em vez de excluir.'], 422);
    }
    $db->prepare('DELETE FROM fornecedores WHERE id = ?')->execute([$id]);
    responder(['sucesso' => true]);
} catch (Throwable $e) {
    falha($e, 'Falha ao excluir fornecedor');
}
