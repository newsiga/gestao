<?php
/** Cotações com lote/casa, quantidade de itens e de lojas e total escolhido. */
require_once __DIR__ . '/api.php';

try {
    $cotacoes = getDb()->query("
        SELECT c.*, lo.nome AS lote_nome, ca.nome AS casa_nome,
               (SELECT COUNT(*) FROM cotacao_itens i WHERE i.cotacao_id = c.id) AS qtd_itens,
               (SELECT COUNT(*) FROM cotacao_lojas l WHERE l.cotacao_id = c.id) AS qtd_lojas,
               (SELECT COALESCE(SUM(l.valor_total), 0) FROM lancamentos l WHERE l.cotacao_id = c.id) AS total_lancado
        FROM cotacoes c
        JOIN lotes lo ON lo.id = c.lote_id
        LEFT JOIN casas ca ON ca.id = c.casa_id
        ORDER BY c.status = 'aberta' DESC, c.criado_em DESC
    ")->fetchAll();
    responder(['sucesso' => true, 'cotacoes' => $cotacoes]);
} catch (Throwable $e) {
    falha($e, 'Falha ao listar cotações');
}
