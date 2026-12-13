<?php
/**
 * Ações da tela E-mails (admin). POST acao:
 *  - gravar (recebido_id, chamado_id): grava o e-mail em revisão no chamado escolhido, como ação pública;
 *  - descartar (recebido_id): marca como descartado (continua guardado);
 *  - reenviar (fila_id): e-mail com erro volta para a fila, do zero;
 *  - cancelar (fila_id): e-mail ainda pendente não sai.
 */
$PERFIL_API = 'admin';
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/email-entrada.php';
exigir_post();

$u = usuario();
$db = getDb();
$acao = post_opcao('acao', ['gravar', 'descartar', 'reenviar', 'cancelar']);

try {
    if ($acao === 'gravar' || $acao === 'descartar') {
        $st = $db->prepare('SELECT * FROM emails_recebidos WHERE id = ?');
        $st->execute([post_int('recebido_id')]);
        $e = $st->fetch();
        if (!$e) responder(['erro' => 'E-mail não encontrado.'], 404);
        if ($e['status'] !== 'em_revisao') responder(['erro' => 'Este e-mail já foi tratado.'], 422);

        if ($acao === 'descartar') {
            $db->prepare("UPDATE emails_recebidos SET status = 'descartado', motivo = 'Descartado na revisão', revisado_por = ? WHERE id = ?")
               ->execute([$u['id'], $e['id']]);
            aliviar_email_guardado($db, (int) $e['id']);
            responder(['sucesso' => true]);
        }

        $chamadoId = post_int('chamado_id');
        if (!$chamadoId) responder(['erro' => 'Informe o número do chamado.'], 422);
        $p = json_decode($e['conteudo_bruto'], true) ?: [];
        $db->beginTransaction();
        [$status, $motivo, $cid, $acaoId] = processar_entrada($db, $p, (int) $e['id'], $chamadoId);
        if ($status !== 'processado') {
            $db->rollBack();
            responder(['erro' => $motivo ?: 'Não foi possível gravar no chamado.'], 422);
        }
        $db->prepare("UPDATE emails_recebidos SET status = 'processado', motivo = ?, chamado_id = ?, acao_id = ?, revisado_por = ? WHERE id = ?")
           ->execute(['Gravado na revisão', $cid, $acaoId, $u['id'], $e['id']]);
        aliviar_email_guardado($db, (int) $e['id']);
        $db->commit();
        responder(['sucesso' => true, 'chamado_id' => $cid]);
    }

    if ($acao === 'reenviar' || $acao === 'cancelar') {
        $id = post_int('fila_id');
        if ($acao === 'reenviar') {
            $st = $db->prepare("UPDATE fila_email SET status = 'pendente', tentativas = 0, erro = NULL, enviar_apos = NULL WHERE id = ? AND status IN ('erro','suspenso')");
        } else {
            $st = $db->prepare("UPDATE fila_email SET status = 'cancelado', erro = 'Cancelado na tela E-mails' WHERE id = ? AND status = 'pendente'");
        }
        $st->execute([$id]);
        if (!$st->rowCount()) responder(['erro' => 'Não foi possível: o e-mail mudou de situação. Recarregue a lista.'], 422);
        responder(['sucesso' => true]);
    }
    responder(['erro' => 'Ação inválida.'], 422);
} catch (Throwable $ex) {
    if ($db->inTransaction()) $db->rollBack();
    falha($ex, 'Falha na ação');
}
