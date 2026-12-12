<?php
/**
 * Inclui mais um apontamento de horas numa ação da equipe (POST, equipe): chamado_id,
 * acao_id (obrigatório), data, inicio, fim, tipo_hora_id. O consultor é sempre quem
 * está logado. Não existe apontamento sem ação: o cliente pode pedir o extrato do
 * ticket e cada hora precisa ter a ação que a justifica (Felipe, 12/12/2026).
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
if (!$acaoId) responder(['erro' => 'Todo apontamento precisa estar ligado a uma ação.'], 422);
$st = $db->prepare("SELECT 1 FROM chamado_acoes a JOIN usuarios u ON u.id = a.autor_id
                    WHERE a.id = ? AND a.chamado_id = ? AND u.tipo IN ('consultor','admin')");
$st->execute([$acaoId, $chamado['id']]);
if (!$st->fetchColumn()) responder(['erro' => 'Ação da equipe não encontrada neste chamado.'], 422);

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
