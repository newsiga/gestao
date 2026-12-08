<?php
/** Comprovantes de um lançamento (GET lancamento_id). */
require_once __DIR__ . '/api.php';

$lancamentoId = filter_input(INPUT_GET, 'lancamento_id', FILTER_VALIDATE_INT);
if (!$lancamentoId) responder(['erro' => 'Lançamento inválido.'], 422);

try {
    $st = getDb()->prepare('SELECT id, nome_original, tipo, tamanho, enviado_por, criado_em FROM anexos WHERE lancamento_id = ? ORDER BY id');
    $st->execute([$lancamentoId]);
    responder(['sucesso' => true, 'anexos' => $st->fetchAll()]);
} catch (Throwable $e) {
    falha($e, 'Falha ao listar comprovantes');
}
