<?php
/**
 * Dados do painel: casas com custo e resultado (calculos.php), totais,
 * acerto entre os sócios, contas a pagar e gasto por etapa.
 */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/calculos.php';

try {
    $db = getDb();
    $casas = calcular_casas($db);

    // Quem colocou dinheiro na obra: só lançamentos pagos, por sócio.
    // Abate do terreno fica fora do acerto 50/50: quem pagou recebe de volta
    // no repasse do lote à família.
    $aportes = ['felipe' => 0.0, 'valencacosta' => 0.0, 'sem_info' => 0.0];
    $reembolsoTerreno = ['felipe' => 0.0, 'valencacosta' => 0.0, 'sem_info' => 0.0];
    foreach ($db->query("SELECT categoria = 'terreno' AS terreno, COALESCE(pago_por,'sem_info') AS quem, SUM(valor_total) AS total FROM lancamentos WHERE status='pago' GROUP BY terreno, quem") as $r) {
        if ($r['terreno']) $reembolsoTerreno[$r['quem']] = (float) $r['total'];
        else $aportes[$r['quem']] = (float) $r['total'];
    }

    // Gasto total direto no banco (a soma das casas arredonda o rateio do lote)
    $gastoTotal = (float) $db->query("SELECT COALESCE(SUM(valor_total),0) FROM lancamentos WHERE categoria <> 'terreno'")->fetchColumn();

    $aPagar = $db->query("
        SELECT l.id, l.data, l.descricao, l.valor_total, f.nome AS fornecedor,
               COALESCE(c.nome, CONCAT(lo.nome, ' (rateio)')) AS destino
        FROM lancamentos l
        JOIN lotes lo ON lo.id = l.lote_id
        LEFT JOIN casas c ON c.id = l.casa_id
        LEFT JOIN fornecedores f ON f.id = l.fornecedor_id
        WHERE l.status = 'a_pagar'
        ORDER BY l.data
    ")->fetchAll();

    $porEtapa = $db->query("
        SELECT etapa, SUM(valor_total) AS total
        FROM lancamentos
        WHERE categoria NOT IN ('comissao','imposto','terreno')
        GROUP BY etapa
    ")->fetchAll();

    $porCategoria = $db->query("
        SELECT categoria, SUM(valor_total) AS total
        FROM lancamentos
        GROUP BY categoria
    ")->fetchAll();

    responder([
        'sucesso' => true,
        'usuario' => nome_usuario_atual(),
        'casas' => $casas,
        'aportes' => $aportes,
        'reembolso_terreno' => $reembolsoTerreno,
        'gasto_total' => round($gastoTotal, 2),
        'a_pagar' => $aPagar,
        'por_etapa' => $porEtapa,
        'por_categoria' => $porCategoria,
    ]);
} catch (Throwable $e) {
    falha($e, 'Falha ao montar o painel');
}
