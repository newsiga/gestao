<?php
/** Cria (sem id) ou altera (com id) uma casa. Orçamento e terreno vazios = valor dos parâmetros. */
require_once __DIR__ . '/api.php';
exigir_post();

$id = post_int('id');
$loteId = post_int('lote_id');
$nome = post_texto('nome');
$status = post_opcao('status', ['planejada', 'em_obra', 'pronta', 'vendida', 'recebida']) ?? 'planejada';

$erros = [];
if (!$loteId) $erros[] = 'Lote é obrigatório.';
if ($nome === null) $erros[] = 'Nome da casa é obrigatório.';
if ($erros) responder(['erro' => 'Dados inválidos', 'detalhes' => $erros], 422);

$campos = [
    $loteId, $nome, post_decimal('area_m2'), $status,
    post_data('data_inicio'), post_data('data_fim'),
    post_decimal('orcamento'), post_decimal('valor_terreno'),
    post_data('terreno_repassado_em'), post_texto('observacao'),
];

try {
    $db = getDb();
    if ($id) {
        $campos[] = $id;
        $db->prepare('UPDATE casas SET lote_id=?, nome=?, area_m2=?, status=?, data_inicio=?, data_fim=?, orcamento=?, valor_terreno=?, terreno_repassado_em=?, observacao=? WHERE id=?')
           ->execute($campos);
    } else {
        $db->prepare('INSERT INTO casas (lote_id, nome, area_m2, status, data_inicio, data_fim, orcamento, valor_terreno, terreno_repassado_em, observacao) VALUES (?,?,?,?,?,?,?,?,?,?)')
           ->execute($campos);
        $id = (int) $db->lastInsertId();
    }
    responder(['sucesso' => true, 'id' => $id]);
} catch (Throwable $e) {
    falha($e, 'Falha ao gravar casa');
}
