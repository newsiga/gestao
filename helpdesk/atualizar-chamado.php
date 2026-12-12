<?php
/**
 * Classificação e atribuição pela equipe. POST: chamado_id e os campos que
 * mudaram: servico_id, categoria_id, urgencia, equipe_id, responsavel_id,
 * cobrar_cliente (só admin), status (resolvido | cancelado | em_atendimento).
 * Cada mudança grava o histórico.
 */
$PERFIL_API = 'equipe';
require_once __DIR__ . '/api.php';
exigir_post();

$u = usuario();
$chamado = ($id = post_int('chamado_id')) ? carregar_chamado($id) : null;
if (!$chamado) responder(['erro' => 'Chamado não encontrado.'], 404);

$db = getDb();

/** Nome de um registro para o histórico. */
function nome_de(PDO $db, string $tabela, ?int $id): ?string
{
    if (!$id) return null;
    $st = $db->prepare("SELECT nome FROM $tabela WHERE id = ?");
    $st->execute([$id]);
    return $st->fetchColumn() ?: null;
}

try {
    $db->beginTransaction();
    $sets = [];
    $vals = [];

    foreach (['servico_id' => ['servicos', 'servico'], 'categoria_id' => ['categorias', 'categoria']] as $campo => [$tabela, $hist]) {
        if (!array_key_exists($campo, $_POST)) continue;
        $novo = post_int($campo);
        if ($novo === ($chamado[$campo] !== null ? (int) $chamado[$campo] : null)) continue;
        if ($novo && !nome_de($db, $tabela, $novo)) responder(['erro' => 'Valor inválido em ' . $hist . '.'], 422);
        $sets[] = "$campo = ?"; $vals[] = $novo;
        registrar_historico((int) $chamado['id'], $hist, nome_de($db, $tabela, $chamado[$campo] ? (int) $chamado[$campo] : null), nome_de($db, $tabela, $novo), (int) $u['id']);
    }

    if (array_key_exists('urgencia', $_POST)) {
        $novo = post_opcao('urgencia', array_keys(URGENCIAS));
        if ($novo !== $chamado['urgencia']) {
            $sets[] = 'urgencia = ?'; $vals[] = $novo;
            registrar_historico((int) $chamado['id'], 'urgencia', URGENCIAS[$chamado['urgencia'] ?? ''] ?? null, URGENCIAS[$novo ?? ''] ?? null, (int) $u['id']);
        }
    }

    // Responsável = equipe » consultor
    if (array_key_exists('responsavel_id', $_POST) || array_key_exists('equipe_id', $_POST)) {
        $novaEquipe = array_key_exists('equipe_id', $_POST) ? post_int('equipe_id') : ($chamado['equipe_id'] ? (int) $chamado['equipe_id'] : null);
        $novoResp = array_key_exists('responsavel_id', $_POST) ? post_int('responsavel_id') : ($chamado['responsavel_id'] ? (int) $chamado['responsavel_id'] : null);
        if ($novoResp) {
            $st = $db->prepare("SELECT 1 FROM usuarios WHERE id = ? AND tipo IN ('consultor','admin') AND status = 'ativo'");
            $st->execute([$novoResp]);
            if (!$st->fetchColumn()) responder(['erro' => 'Consultor inválido.'], 422);
        }
        $antes = rotulo_responsavel($chamado['equipe_id'] ? (int) $chamado['equipe_id'] : null, $chamado['responsavel_id'] ? (int) $chamado['responsavel_id'] : null);
        $depois = rotulo_responsavel($novaEquipe, $novoResp);
        if ($antes !== $depois) {
            $sets[] = 'equipe_id = ?'; $vals[] = $novaEquipe;
            $sets[] = 'responsavel_id = ?'; $vals[] = $novoResp;
            registrar_historico((int) $chamado['id'], 'responsavel', $antes, $depois, (int) $u['id']);
        }
    }

    if (array_key_exists('cobrar_cliente', $_POST)) {
        if (!eh_admin()) responder(['erro' => 'Só o administrador muda a cobrança do chamado.'], 403);
        $novo = post_bool('cobrar_cliente');
        if ($novo !== (int) $chamado['cobrar_cliente']) {
            $sets[] = 'cobrar_cliente = ?'; $vals[] = $novo;
            registrar_historico((int) $chamado['id'], 'cobrar_cliente', $chamado['cobrar_cliente'] ? 'Sim' : 'Não', $novo ? 'Sim' : 'Não', (int) $u['id']);
        }
    }

    if ($sets) {
        $vals[] = $chamado['id'];
        $db->prepare('UPDATE chamados SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);
    }

    // Status: ao atribuir um chamado Novo, ele vai para Em atendimento
    $atual = carregar_chamado((int) $chamado['id']);
    $status = post_opcao('status', ['resolvido', 'cancelado', 'em_atendimento']);
    if ($status) {
        if ($status === 'em_atendimento' && !in_array($atual['status'], ['resolvido', 'fechado', 'cancelado', 'aguardando'], true)) {
            $status = null; // reabrir só faz sentido para encerrado ou aguardando
        }
        if ($status) {
            mudar_status($atual, $status, null, (int) $u['id']);
            if ($status === 'resolvido') {
                $db->prepare('INSERT INTO aprovacoes_resolucao (chamado_id, token_hash) VALUES (?, ?)')
                   ->execute([$atual['id'], hash('sha256', bin2hex(random_bytes(32)))]);
            }
        }
    } elseif ($atual['status'] === 'novo' && $atual['responsavel_id']) {
        mudar_status($atual, 'em_atendimento', null, (int) $u['id']);
        // Fase 3: e-mail "consultor responsável" para o cliente.
    }

    tocar_chamado((int) $chamado['id']);
    $db->commit();
    responder(['sucesso' => true]);
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao atualizar o chamado');
}
