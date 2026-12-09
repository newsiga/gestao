<?php
/**
 * Reabre uma cotação fechada e apaga os lançamentos que ela gerou. Só se
 * nenhum deles foi pago: depois de pagar, a correção é no lançamento.
 */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/anexos.php';
require_once __DIR__ . '/cotacao-comum.php';
exigir_post();

try {
    $db = getDb();
    $c = carregar_cotacao($db, post_int('cotacao_id'));
    if ($c['status'] === 'aberta') responder(['erro' => 'A cotação já está aberta.'], 422);

    $st = $db->prepare('SELECT id, status FROM lancamentos WHERE cotacao_id = ?');
    $st->execute([$c['id']]);
    $lancamentos = $st->fetchAll();
    foreach ($lancamentos as $l) {
        if ($l['status'] === 'pago') {
            responder(['erro' => 'Algum lançamento desta cotação já foi pago. Corrija pela tela de Lançamentos.'], 422);
        }
    }

    $db->beginTransaction();
    foreach ($lancamentos as $l) {
        apagar_arquivos_do_lancamento($db, (int) $l['id']);
        $db->prepare('DELETE FROM lancamentos WHERE id = ?')->execute([$l['id']]);
    }
    $db->prepare("UPDATE cotacoes SET status = 'aberta', fechada_em = NULL WHERE id = ?")->execute([$c['id']]);
    $db->commit();
    responder(['sucesso' => true, 'apagados' => count($lancamentos)]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao reabrir a cotação');
}
