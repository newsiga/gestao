<?php
/**
 * Dados da tela de Relatórios:
 * - casas: custo, orçamento e resultado (calculos.php);
 * - categorias: gasto de cada casa por categoria, já com o rateio do lote;
 * - semanas: gasto por semana (segunda-feira) e acumulado;
 * - fornecedores: os que mais receberam.
 * Lançamentos da categoria 'terreno' ficam fora: abatem o terreno, não são custo.
 */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/calculos.php';

try {
    $db = getDb();
    $casas = calcular_casas($db);

    // Gasto por casa e categoria, com o gasto do lote dividido entre as casas dele
    $qtdPorLote = [];
    foreach ($casas as $c) $qtdPorLote[$c['lote_id']] = ($qtdPorLote[$c['lote_id']] ?? 0) + 1;

    $categorias = [];
    foreach ($casas as $c) $categorias[$c['id']] = [];

    foreach ($db->query("SELECT casa_id, lote_id, categoria, SUM(valor_total) AS total FROM lancamentos WHERE categoria <> 'terreno' GROUP BY casa_id, lote_id, categoria") as $r) {
        $valor = (float) $r['total'];
        if ($r['casa_id'] !== null) {
            $categorias[$r['casa_id']][$r['categoria']] = ($categorias[$r['casa_id']][$r['categoria']] ?? 0) + $valor;
            continue;
        }
        $n = $qtdPorLote[$r['lote_id']] ?? 0;
        if (!$n) continue;
        foreach ($casas as $c) {
            if ($c['lote_id'] == $r['lote_id']) {
                $categorias[$c['id']][$r['categoria']] = ($categorias[$c['id']][$r['categoria']] ?? 0) + $valor / $n;
            }
        }
    }
    foreach ($categorias as &$cats) {
        foreach ($cats as &$v) $v = round($v, 2);
    }
    unset($cats, $v);

    // Gasto por semana (início na segunda-feira) e acumulado
    $semanas = [];
    $acumulado = 0.0;
    $st = $db->query("
        SELECT DATE_SUB(data, INTERVAL WEEKDAY(data) DAY) AS semana, SUM(valor_total) AS total
        FROM lancamentos WHERE categoria <> 'terreno' GROUP BY semana ORDER BY semana
    ");
    foreach ($st as $r) {
        $acumulado += (float) $r['total'];
        $semanas[] = ['semana' => $r['semana'], 'total' => round((float) $r['total'], 2), 'acumulado' => round($acumulado, 2)];
    }

    $fornecedores = $db->query("
        SELECT f.nome, SUM(l.valor_total) AS total, COUNT(*) AS qtd
        FROM lancamentos l JOIN fornecedores f ON f.id = l.fornecedor_id
        WHERE l.categoria <> 'terreno'
        GROUP BY f.id, f.nome
        ORDER BY total DESC
        LIMIT 10
    ")->fetchAll();

    responder([
        'sucesso' => true,
        'casas' => $casas,
        'categorias' => $categorias,
        'semanas' => $semanas,
        'fornecedores' => $fornecedores,
    ]);
} catch (Throwable $e) {
    falha($e, 'Falha ao montar os relatórios');
}
