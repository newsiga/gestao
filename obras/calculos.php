<?php
/**
 * Regra de custo e resultado por casa. Usado por painel-dados.php e
 * listar-casas.php, para os dois mostrarem sempre o mesmo número.
 *
 * - Custo de obra da casa = lançamentos da própria casa + a parte dela nos
 *   lançamentos do lote (casa_id nulo), rateados igualmente entre as
 *   casas do lote. Comissão, imposto e terreno ficam separados.
 * - Terreno (categoria 'terreno', ex.: IPTU da família pago pela sociedade)
 *   não é custo: abate do valor do terreno a repassar à família, com o
 *   mesmo rateio do lote.
 * - Comissão prevista = Paulinho Rocha (valor fixo) + Fabrício (% do
 *   financiado). Se já foi lançado mais que o previsto, vale o lançado.
 * - Imposto previsto = % sobre a venda; mesma regra do lançado.
 * - Venda: a da negociação mais avançada da casa (fora "desistiu");
 *   sem negociação, o preço padrão dos parâmetros.
 */

function carregar_parametros(PDO $db): array
{
    $p = [];
    foreach ($db->query('SELECT chave, valor FROM parametros') as $r) {
        $p[$r['chave']] = (float) $r['valor'];
    }
    return $p + [
        'preco_venda' => 0, 'valor_terreno' => 0, 'orcamento_construcao' => 0,
        'comissao_paulinho_rocha' => 0, 'fabricio_pct' => 0, 'financiamento_pct' => 0,
        'imposto_venda_pct' => 0, 'prazo_obra_dias' => 0,
    ];
}

function calcular_casas(PDO $db): array
{
    $p = carregar_parametros($db);

    $casas = $db->query("
        SELECT c.*, l.nome AS lote_nome
        FROM casas c JOIN lotes l ON l.id = c.lote_id
        ORDER BY l.nome, c.nome
    ")->fetchAll();

    $casasPorLote = [];
    foreach ($casas as $c) {
        $casasPorLote[$c['lote_id']] = ($casasPorLote[$c['lote_id']] ?? 0) + 1;
    }

    // Totais por casa (diretos) e por lote (a ratear), separados por grupo
    $grupo = "CASE WHEN categoria IN ('comissao','imposto','terreno') THEN categoria ELSE 'obra' END";
    $diretos = [];
    foreach ($db->query("SELECT casa_id, $grupo AS grupo, SUM(valor_total) AS total, SUM(CASE WHEN status='a_pagar' THEN valor_total ELSE 0 END) AS a_pagar FROM lancamentos WHERE casa_id IS NOT NULL GROUP BY casa_id, grupo") as $r) {
        $diretos[$r['casa_id']][$r['grupo']] = $r;
    }
    $doLote = [];
    foreach ($db->query("SELECT lote_id, $grupo AS grupo, SUM(valor_total) AS total, SUM(CASE WHEN status='a_pagar' THEN valor_total ELSE 0 END) AS a_pagar FROM lancamentos WHERE casa_id IS NULL GROUP BY lote_id, grupo") as $r) {
        $doLote[$r['lote_id']][$r['grupo']] = $r;
    }

    // Negociação mais avançada de cada casa
    $ordem = ['interessado' => 1, 'documentacao' => 2, 'credito_aprovado' => 3, 'contrato_assinado' => 4, 'registrado' => 5, 'recebido' => 6];
    $vendas = [];
    foreach ($db->query("SELECT * FROM vendas WHERE estagio <> 'desistiu'") as $v) {
        $atual = $vendas[$v['casa_id']] ?? null;
        if (!$atual || $ordem[$v['estagio']] > $ordem[$atual['estagio']]) {
            $vendas[$v['casa_id']] = $v;
        }
    }

    $resultado = [];
    foreach ($casas as $c) {
        $id = (int) $c['id'];
        $n = max(1, $casasPorLote[$c['lote_id']]);
        $soma = function (string $g, string $campo) use ($diretos, $doLote, $id, $c, $n): float {
            return (float) ($diretos[$id][$g][$campo] ?? 0) + (float) ($doLote[$c['lote_id']][$g][$campo] ?? 0) / $n;
        };

        $custoObra = $soma('obra', 'total');
        $comissaoLancada = $soma('comissao', 'total');
        $impostoLancado = $soma('imposto', 'total');
        $terrenoAbatido = $soma('terreno', 'total');
        $aPagar = $soma('obra', 'a_pagar') + $soma('comissao', 'a_pagar') + $soma('imposto', 'a_pagar') + $soma('terreno', 'a_pagar');

        $venda = $vendas[$id] ?? null;
        $valorVenda = (float) ($venda['valor_venda'] ?? 0) ?: $p['preco_venda'];
        $financiado = (float) ($venda['valor_financiado'] ?? 0) ?: round($valorVenda * $p['financiamento_pct'] / 100, 2);

        $comissaoPrevista = $p['comissao_paulinho_rocha'] + round($financiado * $p['fabricio_pct'] / 100, 2);
        $impostoPrevisto = round($valorVenda * $p['imposto_venda_pct'] / 100, 2);
        $terreno = $c['valor_terreno'] !== null ? (float) $c['valor_terreno'] : $p['valor_terreno'];
        $orcamento = $c['orcamento'] !== null ? (float) $c['orcamento'] : $p['orcamento_construcao'];

        // Para o resultado previsto, a obra conta pelo maior entre o gasto e o orçamento
        // enquanto a casa não estiver pronta (o que falta gastar ainda vai sair).
        $obraConcluida = in_array($c['status'], ['pronta', 'vendida', 'recebida'], true);
        $obraPrevista = $obraConcluida ? $custoObra : max($custoObra, $orcamento);

        $comissao = max($comissaoLancada, $comissaoPrevista);
        $imposto = max($impostoLancado, $impostoPrevisto);
        $resultadoPrevisto = $valorVenda - $terreno - $obraPrevista - $comissao - $imposto;

        $resultado[] = [
            'id' => $id,
            'lote_id' => (int) $c['lote_id'],
            'lote_nome' => $c['lote_nome'],
            'nome' => $c['nome'],
            'area_m2' => $c['area_m2'] !== null ? (float) $c['area_m2'] : null,
            'status' => $c['status'],
            'data_inicio' => $c['data_inicio'],
            'data_fim' => $c['data_fim'],
            'orcamento_proprio' => $c['orcamento'] !== null ? (float) $c['orcamento'] : null,
            'terreno_proprio' => $c['valor_terreno'] !== null ? (float) $c['valor_terreno'] : null,
            'terreno_repassado_em' => $c['terreno_repassado_em'],
            'observacao' => $c['observacao'],
            'orcamento' => $orcamento,
            'custo_obra' => round($custoObra, 2),
            'custo_m2' => ($c['area_m2'] ?? 0) > 0 ? round($custoObra / (float) $c['area_m2'], 2) : null,
            'pct_orcamento' => $orcamento > 0 ? round($custoObra / $orcamento * 100, 1) : null,
            'a_pagar' => round($aPagar, 2),
            'comissao_lancada' => round($comissaoLancada, 2),
            'comissao_prevista' => $comissaoPrevista,
            'imposto_lancado' => round($impostoLancado, 2),
            'imposto_previsto' => $impostoPrevisto,
            'terreno' => $terreno,
            'terreno_abatido' => round($terrenoAbatido, 2),
            'terreno_a_repassar' => round(max(0, $terreno - $terrenoAbatido), 2),
            'valor_venda' => $valorVenda,
            'valor_financiado' => $financiado,
            'venda_estagio' => $venda['estagio'] ?? null,
            'comprador' => $venda['comprador'] ?? null,
            'resultado_previsto' => round($resultadoPrevisto, 2),
            'resultado_por_socio' => round($resultadoPrevisto / 2, 2),
        ];
    }

    return $resultado;
}
