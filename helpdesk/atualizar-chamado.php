<?php
/**
 * Classificação e status pela equipe. POST: chamado_id e os campos de
 * classificação (servico_id, categoria_id, urgencia, responsavel_id,
 * cobrar_cliente só admin) e/ou status (novo | em_atendimento | aguardando | aguardando_totvs |
 * resolvido | cancelado). Regras da classificação em classificacao.php.
 *
 * A tela salva cada campo de classificação assim que ele muda (triagem sem
 * botão, Felipe 12/12/2026). Mudança só de classificação não mexe na
 * "última ação" do chamado.
 *
 * Reabrir: consultor e admin reabrem um chamado Resolvido (status =
 * em_atendimento). Fechado e Cancelado ninguém reabre (regra do Movidesk).
 */
$PERFIL_API = 'equipe';
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/classificacao.php';
require_once __DIR__ . '/email.php';
exigir_post();

$u = usuario();
$chamado = ($id = post_int('chamado_id')) ? carregar_chamado($id) : null;
if (!$chamado) responder(['erro' => 'Chamado não encontrado.'], 404);
$status = post_opcao('status', array_keys(STATUS_EQUIPE));
$db = getDb();

// Reabertura de Resolvido: só o status muda; a classificação continua travada
if ($chamado['status'] === 'resolvido') {
    if ($status !== 'em_atendimento') {
        responder(['erro' => 'Ticket resolvido: a única alteração possível é reabrir (status Em atendimento).'], 422);
    }
    try {
        $db->beginTransaction();
        mudar_status($chamado, 'em_atendimento', null, (int) $u['id'], 'Reaberto pela equipe');
        tocar_chamado((int) $chamado['id']);
        $db->commit();
        responder(['sucesso' => true]);
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        falha($e, 'Falha ao reabrir o chamado');
    }
}

exigir_editavel($chamado);

try {
    $db->beginTransaction();
    $atual = aplicar_classificacao($db, $chamado, $u);

    // Status só muda quando o consultor escolhe; atribuir não muda o status (Felipe, 11/12/2026).
    // Cancelar vale sem classificação (chamado aberto por engano); os demais exigem.
    if ($status && $status !== chave_status($atual)) {
        if ($status !== 'cancelado') exigir_classificado($atual);
        $token = aplicar_status_equipe($atual, $status, (int) $u['id']);
        // Resolvido pelo campo Status, sem texto: e-mail de resolução sem citação
        if ($token) notificar_resolvido($db, (int) $chamado['id'], null, (int) $u['id'], $token);
        tocar_chamado((int) $chamado['id']);
    }

    $db->commit();
    responder(['sucesso' => true]);
} catch (InvalidArgumentException $e) {
    if ($db->inTransaction()) $db->rollBack();
    responder(['erro' => $e->getMessage()], 422);
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao atualizar o chamado');
}
