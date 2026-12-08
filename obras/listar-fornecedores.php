<?php
/** Fornecedores com total comprado, a pagar e data da última compra. */
require_once __DIR__ . '/api.php';

try {
    $fornecedores = getDb()->query("
        SELECT f.*,
               COALESCE(SUM(l.valor_total), 0) AS total_comprado,
               COALESCE(SUM(CASE WHEN l.status = 'a_pagar' THEN l.valor_total ELSE 0 END), 0) AS total_a_pagar,
               MAX(l.data) AS ultima_compra
        FROM fornecedores f
        LEFT JOIN lancamentos l ON l.fornecedor_id = f.id
        GROUP BY f.id
        ORDER BY f.nome
    ")->fetchAll();
    responder(['sucesso' => true, 'fornecedores' => $fornecedores]);
} catch (Throwable $e) {
    falha($e, 'Falha ao listar fornecedores');
}
