<?php
/** Cria (sem id) ou altera (com id) o cabeçalho de uma cotação. */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/cotacao-comum.php';
exigir_post();

$id = post_int('id');
$nome = post_texto('nome');
$loteId = post_int('lote_id');
$casaId = post_int('casa_id');
$etapa = post_opcao('etapa', ['fundacao', 'alvenaria', 'laje_coberta', 'instalacoes', 'acabamento', 'documentacao', 'geral']) ?? 'geral';

$erros = [];
if ($nome === null) $erros[] = 'Dê um nome à cotação.';
if (!$loteId) $erros[] = 'Escolha o lote.';
if ($erros) responder(['erro' => 'Dados inválidos', 'detalhes' => $erros], 422);

try {
    $db = getDb();
    if ($casaId) {
        $st = $db->prepare('SELECT lote_id FROM casas WHERE id = ?');
        $st->execute([$casaId]);
        if ((int) $st->fetchColumn() !== $loteId) responder(['erro' => 'A casa não é desse lote.'], 422);
    }

    $campos = [$nome, $loteId, $casaId, $etapa, post_texto('observacao')];
    if ($id) {
        exigir_aberta(carregar_cotacao($db, $id));
        $campos[] = $id;
        $db->prepare('UPDATE cotacoes SET nome=?, lote_id=?, casa_id=?, etapa=?, observacao=? WHERE id=?')->execute($campos);
    } else {
        $campos[] = usuario_atual();
        $db->prepare('INSERT INTO cotacoes (nome, lote_id, casa_id, etapa, observacao, criado_por) VALUES (?,?,?,?,?,?)')->execute($campos);
        $id = (int) $db->lastInsertId();
    }
    responder(['sucesso' => true, 'id' => $id]);
} catch (Throwable $e) {
    falha($e, 'Falha ao gravar a cotação');
}
