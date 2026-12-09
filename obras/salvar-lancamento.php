<?php
/**
 * Cria (sem id) ou altera (com id) um lançamento. Sem casa = gasto do
 * lote todo, rateado entre as casas dele. Se vierem quantidade e valor
 * unitário, o total é calculado aqui.
 */
require_once __DIR__ . '/api.php';
exigir_post();

$id = post_int('id');
$data = post_data('data');
$loteId = post_int('lote_id');
$casaId = post_int('casa_id');
$categoria = post_opcao('categoria', ['material', 'mao_de_obra', 'servico', 'documentacao', 'comissao', 'imposto', 'terreno', 'outros']);
$etapa = post_opcao('etapa', ['fundacao', 'alvenaria', 'laje_coberta', 'instalacoes', 'acabamento', 'documentacao', 'geral']) ?? 'geral';
$descricao = post_texto('descricao');
$quantidade = post_decimal('quantidade');
$unitario = post_decimal('valor_unitario');
$total = post_decimal('valor_total');
$status = post_opcao('status', ['a_pagar', 'pago']) ?? 'pago';
$dataPagamento = post_data('data_pagamento');
$pagoPor = post_opcao('pago_por', ['felipe', 'valencacosta']);

if ($quantidade !== null && $unitario !== null) {
    $total = round($quantidade * $unitario, 2);
}
if ($status === 'pago' && $dataPagamento === null) {
    $dataPagamento = $data;
}
if ($status === 'a_pagar') {
    $dataPagamento = null;
}

$erros = [];
if ($data === null) $erros[] = 'Data é obrigatória.';
if (!$loteId) $erros[] = 'Lote é obrigatório.';
if ($categoria === null) $erros[] = 'Categoria inválida.';
if ($descricao === null) $erros[] = 'Descrição é obrigatória.';
if ($total === null || $total <= 0) $erros[] = 'Valor deve ser maior que zero.';

try {
    $db = getDb();
    if ($casaId) {
        $st = $db->prepare('SELECT lote_id FROM casas WHERE id = ?');
        $st->execute([$casaId]);
        $casa = $st->fetch();
        if (!$casa || (int) $casa['lote_id'] !== $loteId) $erros[] = 'A casa não pertence ao lote escolhido.';
    }
    if ($erros) responder(['erro' => 'Dados inválidos', 'detalhes' => $erros], 422);

    $campos = [
        $data, $loteId, $casaId, post_int('fornecedor_id'), $categoria, $etapa, $descricao,
        $quantidade, $unitario, $total, $status, $dataPagamento, post_texto('forma_pagamento'), $pagoPor,
    ];

    if ($id) {
        $campos[] = $id;
        $db->prepare('UPDATE lancamentos SET data=?, lote_id=?, casa_id=?, fornecedor_id=?, categoria=?, etapa=?, descricao=?, quantidade=?, valor_unitario=?, valor_total=?, status=?, data_pagamento=?, forma_pagamento=?, pago_por=? WHERE id=?')
           ->execute($campos);
    } else {
        $campos[] = usuario_atual();
        $db->prepare('INSERT INTO lancamentos (data, lote_id, casa_id, fornecedor_id, categoria, etapa, descricao, quantidade, valor_unitario, valor_total, status, data_pagamento, forma_pagamento, pago_por, lancado_por) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
           ->execute($campos);
        $id = (int) $db->lastInsertId();
    }
    responder(['sucesso' => true, 'id' => $id]);
} catch (Throwable $e) {
    falha($e, 'Falha ao gravar lançamento');
}
