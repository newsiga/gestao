<?php
/**
 * Exclui um apontamento de horas (POST, equipe): id.
 * O consultor exclui só os próprios; o admin, os de qualquer consultor.
 * A exclusão fica no histórico do chamado.
 */
$PERFIL_API = 'equipe';
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/apontamentos.php';
exigir_post();

$u = usuario();
$id = post_int('id');
if (!$id) responder(['erro' => 'Apontamento inválido.'], 422);

try {
    $db = getDb();
    $db->beginTransaction();
    $st = $db->prepare('SELECT ap.*, t.nome AS tipo_nome, u.nome AS consultor
                        FROM apontamentos ap JOIN tipos_hora t ON t.id = ap.tipo_hora_id JOIN usuarios u ON u.id = ap.consultor_id
                        WHERE ap.id = ? FOR UPDATE');
    $st->execute([$id]);
    $ap = $st->fetch();
    if (!$ap) { $db->rollBack(); responder(['erro' => 'Apontamento não encontrado.'], 404); }
    exigir_editavel(carregar_chamado((int) $ap['chamado_id']));
    if ((int) $ap['consultor_id'] !== (int) $u['id'] && !eh_admin()) {
        $db->rollBack();
        responder(['erro' => 'Só quem apontou (ou o administrador) pode excluir este apontamento.'], 403);
    }
    $db->prepare('DELETE FROM apontamentos WHERE id = ?')->execute([$id]);
    registrar_historico((int) $ap['chamado_id'], 'apontamento', descrever_apontamento($ap, $ap['consultor']), null, (int) $u['id'], 'Apontamento excluído');
    $db->commit();
    responder(['sucesso' => true]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao excluir o apontamento');
}
