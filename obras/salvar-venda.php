<?php
/** Cria (sem id) ou altera (com id) uma negociação de venda. */
require_once __DIR__ . '/api.php';
exigir_post();

$id = post_int('id');
$casaId = post_int('casa_id');
$comprador = post_texto('comprador');
$estagio = post_opcao('estagio', ['interessado', 'documentacao', 'credito_aprovado', 'contrato_assinado', 'registrado', 'recebido', 'desistiu']);

$erros = [];
if (!$casaId) $erros[] = 'Casa é obrigatória.';
if ($comprador === null) $erros[] = 'Nome do comprador é obrigatório.';
if ($estagio === null) $erros[] = 'Estágio inválido.';
if ($erros) responder(['erro' => 'Dados inválidos', 'detalhes' => $erros], 422);

$campos = [
    $casaId, $comprador, post_texto('telefone'), $estagio,
    post_decimal('valor_venda'), post_decimal('valor_financiado'),
    post_data('data_contrato'), post_data('data_recebimento'), post_texto('observacao'),
];

try {
    $db = getDb();
    if ($id) {
        $campos[] = $id;
        $db->prepare('UPDATE vendas SET casa_id=?, comprador=?, telefone=?, estagio=?, valor_venda=?, valor_financiado=?, data_contrato=?, data_recebimento=?, observacao=? WHERE id=?')->execute($campos);
    } else {
        $db->prepare('INSERT INTO vendas (casa_id, comprador, telefone, estagio, valor_venda, valor_financiado, data_contrato, data_recebimento, observacao) VALUES (?,?,?,?,?,?,?,?,?)')->execute($campos);
        $id = (int) $db->lastInsertId();
    }
    responder(['sucesso' => true, 'id' => $id]);
} catch (Throwable $e) {
    falha($e, 'Falha ao gravar venda');
}
