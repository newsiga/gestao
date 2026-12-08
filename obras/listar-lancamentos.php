<?php
/** Lançamentos com filtros opcionais (GET): lote_id, casa_id, fornecedor_id, categoria, status, de, ate. */
require_once __DIR__ . '/api.php';

$where = [];
$args = [];
foreach (['lote_id' => 'l.lote_id', 'fornecedor_id' => 'l.fornecedor_id'] as $param => $col) {
    $v = filter_input(INPUT_GET, $param, FILTER_VALIDATE_INT);
    if ($v) { $where[] = "$col = ?"; $args[] = $v; }
}
// casa_id: a casa e também os lançamentos do lote dela (rateio)
$casaId = filter_input(INPUT_GET, 'casa_id', FILTER_VALIDATE_INT);
if ($casaId) {
    $where[] = '(l.casa_id = ? OR (l.casa_id IS NULL AND l.lote_id = (SELECT lote_id FROM casas WHERE id = ?)))';
    array_push($args, $casaId, $casaId);
}
foreach (['categoria', 'status'] as $param) {
    $v = trim((string) ($_GET[$param] ?? ''));
    if ($v !== '') { $where[] = "l.$param = ?"; $args[] = $v; }
}
if (!empty($_GET['de']))  { $where[] = 'l.data >= ?'; $args[] = $_GET['de']; }
if (!empty($_GET['ate'])) { $where[] = 'l.data <= ?'; $args[] = $_GET['ate']; }

$sql = "
    SELECT l.*, f.nome AS fornecedor_nome, c.nome AS casa_nome, lo.nome AS lote_nome,
           (SELECT COUNT(*) FROM anexos a WHERE a.lancamento_id = l.id) AS qtd_anexos
    FROM lancamentos l
    JOIN lotes lo ON lo.id = l.lote_id
    LEFT JOIN casas c ON c.id = l.casa_id
    LEFT JOIN fornecedores f ON f.id = l.fornecedor_id
    " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
    ORDER BY l.data DESC, l.id DESC
    LIMIT 1000
";

try {
    $st = getDb()->prepare($sql);
    $st->execute($args);
    responder(['sucesso' => true, 'lancamentos' => $st->fetchAll()]);
} catch (Throwable $e) {
    falha($e, 'Falha ao listar lançamentos');
}
