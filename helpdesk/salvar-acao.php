<?php
/**
 * Nova ação num chamado. POST multipart: chamado_id, texto, arquivos[];
 * equipe também: publica (1/0) e resolver (1 = "Enviar e marcar como resolvido").
 * Regras de status: docs/helpdesk.md, seção "Regras de status".
 */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/anexos.php';
exigir_post();

$u = usuario();
$chamado = ($id = post_int('chamado_id')) ? carregar_chamado($id) : null;
if (!$chamado || !pode_ver_chamado($chamado)) responder(['erro' => 'Chamado não encontrado.'], 404);

$equipe = eh_equipe();
$publica = $equipe ? post_bool('publica') : 1;
$resolver = $equipe && $publica && post_bool('resolver');
$texto = post_texto('texto');
$encerrado = in_array($chamado['status'], ['fechado', 'cancelado'], true);

if (!$texto) responder(['erro' => 'Escreva o texto da ação.'], 422);
if ($encerrado && $publica) {
    responder(['erro' => $equipe ? 'Chamado encerrado: só é possível registrar ação interna.' : 'Este chamado já foi encerrado. Abra um novo chamado.'], 422);
}

try {
    $arquivos = validar_uploads();
} catch (InvalidArgumentException $e) {
    responder(['erro' => $e->getMessage()], 422);
}

try {
    $db = getDb();
    $db->beginTransaction();

    $db->prepare('INSERT INTO chamado_acoes (chamado_id, autor_id, publica, texto_html, origem) VALUES (?,?,?,?,?)')
       ->execute([$chamado['id'], $u['id'], $publica, texto_para_html($texto), $equipe ? 'equipe' : 'portal']);
    $acaoId = (int) $db->lastInsertId();
    gravar_anexos($db, $acaoId, $arquivos);

    if (!$equipe) {
        // Resposta do cliente reabre Aguardando e Resolvido
        if (in_array($chamado['status'], ['aguardando', 'resolvido'], true)) {
            mudar_status($chamado, 'em_atendimento', null, (int) $u['id'], 'Resposta do cliente');
        }
    } elseif ($publica) {
        if ($resolver) {
            mudar_status($chamado, 'resolvido', null, (int) $u['id']);
            // Registro do Concordo / Não concordo (o token vai no e-mail, fase 3)
            $db->prepare('INSERT INTO aprovacoes_resolucao (chamado_id, token_hash) VALUES (?, ?)')
               ->execute([$chamado['id'], hash('sha256', bin2hex(random_bytes(32)))]);
        } else {
            mudar_status($chamado, 'aguardando', 'retorno_cliente', (int) $u['id']);
        }
    }
    tocar_chamado((int) $chamado['id']);
    $db->commit();

    // Fase 3: ação pública da equipe enfileira o e-mail da interação (ou o de resolução).
    responder(['sucesso' => true, 'acao_id' => $acaoId]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao gravar a ação');
}
