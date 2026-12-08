<?php
/** Lotes e casas, com custo e resultado de cada casa (calculos.php). */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/calculos.php';

try {
    $db = getDb();
    $lotes = $db->query("
        SELECT l.*, (SELECT COUNT(*) FROM casas c WHERE c.lote_id = l.id) AS qtd_casas
        FROM lotes l ORDER BY l.nome
    ")->fetchAll();
    responder(['sucesso' => true, 'lotes' => $lotes, 'casas' => calcular_casas($db)]);
} catch (Throwable $e) {
    falha($e, 'Falha ao listar casas');
}
