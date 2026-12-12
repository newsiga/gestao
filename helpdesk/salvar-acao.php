<?php
/**
 * Nova ação num chamado. POST multipart: chamado_id, texto, arquivos[];
 * equipe também: publica (1/0) e novo_status (vazio = mantém; em_atendimento,
 * aguardando ou resolvido). A ação da equipe NÃO muda o status sozinha: quem
 * decide é o consultor (decisão do Felipe, 11/12/2026).
 * Equipe, opcional: apontar = 1 com ap_data, ap_inicio, ap_fim e ap_tipo_hora_id
 * (apontamento de horas do próprio consultor, gravado junto com a ação).
 * Regras de status: docs/helpdesk.md, seção "Regras de status".
 */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/anexos.php';
require_once __DIR__ . '/apontamentos.php';
exigir_post();

$u = usuario();
$chamado = ($id = post_int('chamado_id')) ? carregar_chamado($id) : null;
if (!$chamado || !pode_ver_chamado($chamado)) responder(['erro' => 'Chamado não encontrado.'], 404);

$equipe = eh_equipe();
$publica = $equipe ? post_bool('publica') : 1;
$novoStatus = $equipe ? post_opcao('novo_status', ['em_atendimento', 'aguardando', 'resolvido']) : null;
if ($novoStatus && $novoStatus !== 'em_atendimento' && !$publica) {
    responder(['erro' => 'Aguardando cliente e Resolvido exigem uma ação pública, que o cliente vê.'], 422);
}
$texto = post_texto('texto');
$encerrado = in_array($chamado['status'], ['fechado', 'cancelado'], true);

if ($equipe) exigir_classificado($chamado);
if (!$texto) responder(['erro' => 'Escreva o texto da ação.'], 422);
if ($encerrado && $publica) {
    responder(['erro' => $equipe ? 'Chamado encerrado: só é possível registrar ação interna.' : 'Este chamado já foi encerrado. Abra um novo chamado.'], 422);
}

$apontamento = null;
try {
    $arquivos = validar_uploads();
    if ($equipe && post_bool('apontar')) $apontamento = ler_apontamento('ap_');
} catch (InvalidArgumentException $e) {
    responder(['erro' => $e->getMessage()], 422);
}

try {
    $db = getDb();
    $db->beginTransaction();

    $db->prepare('INSERT INTO chamado_acoes (chamado_id, autor_id, publica, texto_html, origem) VALUES (?,?,?,?,?)')
       ->execute([$chamado['id'], $u['id'], $publica, texto_para_html($texto), $equipe ? 'equipe' : 'portal']);
    $acaoId = (int) $db->lastInsertId();
    // Apontamento antes dos anexos: se houver conflito de horário, nenhum arquivo é gravado em disco
    if ($apontamento) gravar_apontamento($db, (int) $chamado['id'], $acaoId, $u, $apontamento, (int) $u['id']);
    gravar_anexos($db, $acaoId, $arquivos);

    if (!$equipe) {
        // Resposta do cliente reabre Aguardando e Resolvido
        if (in_array($chamado['status'], ['aguardando', 'resolvido'], true)) {
            mudar_status($chamado, 'em_atendimento', null, (int) $u['id'], 'Resposta do cliente');
        }
    } elseif ($novoStatus) {
        aplicar_status_equipe($chamado, $novoStatus, (int) $u['id']);
    }
    tocar_chamado((int) $chamado['id']);
    $db->commit();

    // Fase 3: ação pública da equipe enfileira o e-mail da interação (ou o de resolução).
    responder(['sucesso' => true, 'acao_id' => $acaoId]);
} catch (InvalidArgumentException $e) {
    if ($db->inTransaction()) $db->rollBack();
    responder(['erro' => $e->getMessage()], 422);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao gravar a ação');
}
