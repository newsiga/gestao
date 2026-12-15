<?php
/**
 * Concordo / Não concordo do cliente, pelo portal. POST: chamado_id, resposta.
 * Não concordo devolve o chamado ao consultor como Em atendimento.
 * (Fase 3: o mesmo pelos links do e-mail, com token e sem login.)
 */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/email.php';
exigir_post();

$u = usuario();
if (eh_equipe()) responder(['erro' => 'Só o cliente responde à resolução.'], 403);

$chamado = ($id = post_int('chamado_id')) ? carregar_chamado($id) : null;
if (!$chamado || !pode_ver_chamado($chamado)) responder(['erro' => 'Chamado não encontrado.'], 404);
if ($chamado['status'] !== 'resolvido') responder(['erro' => 'O chamado não está resolvido.'], 422);

$resposta = post_opcao('resposta', ['concordo', 'nao_concordo']);
if (!$resposta) responder(['erro' => 'Resposta inválida.'], 422);

try {
    $db = getDb();
    $db->beginTransaction();

    // Usa o registro aberto na resolução; se não houver, cria um
    $st = $db->prepare('SELECT id FROM aprovacoes_resolucao WHERE chamado_id = ? AND resposta IS NULL ORDER BY id DESC LIMIT 1');
    $st->execute([$chamado['id']]);
    $apId = $st->fetchColumn();
    if ($apId) {
        $db->prepare('UPDATE aprovacoes_resolucao SET resposta = ?, respondido_em = NOW() WHERE id = ?')->execute([$resposta, $apId]);
    } else {
        $db->prepare('INSERT INTO aprovacoes_resolucao (chamado_id, token_hash, resposta, respondido_em) VALUES (?,?,?,NOW())')
           ->execute([$chamado['id'], hash('sha256', bin2hex(random_bytes(32))), $resposta]);
    }

    if ($resposta === 'nao_concordo') {
        mudar_status($chamado, 'em_atendimento', null, (int) $u['id'], 'Cliente não concordou com a resolução');
        marcar_cliente_respondeu((int) $chamado['id']);
        notificar_resposta_cliente($db, (int) $chamado['id'], null, 'nao_concordo', (string) $u['nome']);
    } else {
        registrar_historico((int) $chamado['id'], 'status', 'Resolvido', 'Resolvido', (int) $u['id'], 'Cliente concordou com a resolução');
    }
    tocar_chamado((int) $chamado['id']);
    $db->commit();
    responder(['sucesso' => true]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao registrar a resposta');
}
