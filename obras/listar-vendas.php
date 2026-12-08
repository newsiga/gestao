<?php
/** Negociações de venda, com a casa de cada uma. */
require_once __DIR__ . '/api.php';

try {
    $vendas = getDb()->query("
        SELECT v.*, c.nome AS casa_nome, l.nome AS lote_nome
        FROM vendas v
        JOIN casas c ON c.id = v.casa_id
        JOIN lotes l ON l.id = c.lote_id
        ORDER BY FIELD(v.estagio,'interessado','documentacao','credito_aprovado','contrato_assinado','registrado','recebido','desistiu'), v.atualizado_em DESC
    ")->fetchAll();
    responder(['sucesso' => true, 'vendas' => $vendas]);
} catch (Throwable $e) {
    falha($e, 'Falha ao listar vendas');
}
