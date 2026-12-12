<?php
/**
 * Classificação e status pela equipe. POST: chamado_id e os campos de
 * classificação (servico_id, categoria_id, urgencia, equipe_id, responsavel_id,
 * cobrar_cliente só admin) e/ou status (novo | em_atendimento | aguardando |
 * resolvido | cancelado). Regras da classificação em classificacao.php.
 */
$PERFIL_API = 'equipe';
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/classificacao.php';
exigir_post();

$u = usuario();
$chamado = ($id = post_int('chamado_id')) ? carregar_chamado($id) : null;
if (!$chamado) responder(['erro' => 'Chamado não encontrado.'], 404);
exigir_editavel($chamado);

$db = getDb();
try {
    $db->beginTransaction();
    $atual = aplicar_classificacao($db, $chamado, $u);

    // Status só muda quando o consultor escolhe; atribuir não muda o status (Felipe, 11/12/2026).
    // Cancelar vale sem classificação (chamado aberto por engano); os demais exigem.
    $status = post_opcao('status', array_keys(STATUS_EQUIPE));
    if ($status && $status !== $atual['status']) {
        if ($status !== 'cancelado') exigir_classificado($atual);
        aplicar_status_equipe($atual, $status, (int) $u['id']);
    }

    tocar_chamado((int) $chamado['id']);
    $db->commit();
    responder(['sucesso' => true]);
} catch (InvalidArgumentException $e) {
    if ($db->inTransaction()) $db->rollBack();
    responder(['erro' => $e->getMessage()], 422);
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao atualizar o chamado');
}
