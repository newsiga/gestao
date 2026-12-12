<?php
/**
 * Inclui um apontamento de horas num chamado (POST, equipe): chamado_id,
 * acao_id (opcional: liga o apontamento a uma ação do chamado), data, inicio,
 * fim, tipo_hora_id. O consultor é sempre quem está logado.
 * Regras em apontamentos.php.
 */
$PERFIL_API = 'equipe';
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/apontamentos.php';
exigir_post();

$u = usuario();
$chamado = ($id = post_int('chamado_id')) ? carregar_chamado($id) : null;
if (!$chamado) responder(['erro' => 'Chamado não encontrado.'], 404);
if ($chamado['status'] === 'cancelado') responder(['erro' => 'Chamado cancelado não recebe apontamento.'], 422);
exigir_classificado($chamado);

$db = getDb();
$acaoId = post_int('acao_id');
if ($acaoId) {
    $st = $db->prepare('SELECT 1 FROM chamado_acoes WHERE id = ? AND chamado_id = ?');
    $st->execute([$acaoId, $chamado['id']]);
    if (!$st->fetchColumn()) responder(['erro' => 'Ação não encontrada neste chamado.'], 422);
}

try {
    $ap = ler_apontamento();
    $db->beginTransaction();
    $novoId = gravar_apontamento($db, (int) $chamado['id'], $acaoId, $u, $ap, (int) $u['id']);
    $db->commit();
    responder(['sucesso' => true, 'id' => $novoId]);
} catch (InvalidArgumentException $e) {
    if ($db->inTransaction()) $db->rollBack();
    responder(['erro' => $e->getMessage()], 422);
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao gravar o apontamento');
}
