<?php
/**
 * Nova ação num chamado. POST multipart: chamado_id, texto, arquivos[].
 *
 * Equipe, além disso:
 * - publica (1/0) e novo_status (vazio = mantém; em_atendimento, aguardando ou
 *   resolvido). A ação NÃO muda o status sozinha: quem decide é o consultor
 *   (decisão do Felipe, 11/12/2026).
 * - Campos de classificação (servico_id, categoria_id, urgencia,
 *   responsavel_id): gravados junto com a ação. O chamado precisa
 *   ficar classificado, senão nada é gravado (Felipe, 12/12/2026).
 * - Apontamento obrigatório: ap_data, ap_inicio, ap_fim (tipo de hora automático, HD-05). Toda ação
 *   da equipe tem horas (Felipe, 12/12/2026).
 * Regras de status: docs/helpdesk.md, seção "Regras de status".
 */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/anexos.php';
require_once __DIR__ . '/apontamentos.php';
require_once __DIR__ . '/classificacao.php';
require_once __DIR__ . '/email.php';
exigir_post();

$u = usuario();
$chamado = ($id = post_int('chamado_id')) ? carregar_chamado($id) : null;
if (!$chamado || !pode_ver_chamado($chamado)) responder(['erro' => 'Chamado não encontrado.'], 404);

$equipe = eh_equipe();
$publica = $equipe ? post_bool('publica') : 1;
$novoStatus = $equipe ? post_opcao('novo_status', ['em_atendimento', 'aguardando', 'aguardando_totvs', 'resolvido']) : null;
if ($novoStatus && !in_array($novoStatus, ['em_atendimento', 'aguardando_totvs'], true) && !$publica) {
    responder(['erro' => 'Aguardando cliente e Resolvido exigem uma ação pública, que o cliente vê.'], 422);
}
$texto = post_texto('texto');
$incluirAssinatura = $equipe && $publica && post_bool('incluir_assinatura');
$encerrado = in_array($chamado['status'], ['fechado', 'cancelado'], true);

if ($equipe) exigir_editavel($chamado);
if (!$texto) responder(['erro' => 'Escreva o texto da ação.'], 422);
if ($encerrado && $publica) {
    responder(['erro' => $equipe ? 'Chamado encerrado: só é possível registrar ação interna.' : 'Este chamado já foi encerrado. Abra um novo chamado.'], 422);
}

$apontamento = null;
try {
    $arquivos = validar_uploads();
    if ($equipe) $apontamento = ler_apontamento('ap_');
} catch (InvalidArgumentException $e) {
    responder(['erro' => $e->getMessage()], 422);
}

try {
    $db = getDb();
    $db->beginTransaction();

    if ($equipe) {
        // Classificação vai junto com o Enviar; sem ela completa, nada é gravado
        $chamado = aplicar_classificacao($db, $chamado, $u);
        exigir_classificado($chamado);
    }

    $html = texto_para_html($texto);
    if ($incluirAssinatura) {
        // Assinatura de quem responde no fim da ação pública: portal e e-mail (Felipe, 16/12/2026)
        $st = $db->prepare('SELECT assinatura FROM usuarios WHERE id = ?');
        $st->execute([$u['id']]);
        $ass = assinatura_html($st->fetchColumn() ?: '');
        if ($ass !== '') $html .= '<br><br><div class="assinatura-email">' . $ass . '</div>';
    }
    $db->prepare('INSERT INTO chamado_acoes (chamado_id, autor_id, publica, texto_html, origem) VALUES (?,?,?,?,?)')
       ->execute([$chamado['id'], $u['id'], $publica, $html, $equipe ? 'equipe' : 'portal']);
    $acaoId = (int) $db->lastInsertId();
    // Apontamento antes dos anexos: se houver conflito de horário, nenhum arquivo é gravado em disco
    if ($apontamento) gravar_apontamento($db, (int) $chamado['id'], $acaoId, $u, $apontamento, (int) $u['id']);
    gravar_anexos($db, $acaoId, $arquivos);

    if (!$equipe) {
        // Resposta do cliente reabre Aguardando » Retorno do cliente e Resolvido.
        // Aguardando » Chamado TOTVS continua: a espera é pela TOTVS (Felipe, 12/12/2026).
        if (aguarda_cliente($chamado) || $chamado['status'] === 'resolvido') {
            mudar_status($chamado, 'em_atendimento', null, (int) $u['id'], 'Resposta do cliente');
        }
        marcar_cliente_respondeu((int) $chamado['id']);
        notificar_resposta_cliente($db, (int) $chamado['id'], $acaoId, 'resposta', (string) $u['nome']);
    } else {
        $token = $novoStatus ? aplicar_status_equipe($chamado, $novoStatus, (int) $u['id']) : null;
        // Ação pública da equipe vai por e-mail: a de resolução com Concordo / Não concordo, as outras como interação
        if ($token) notificar_resolvido($db, (int) $chamado['id'], $publica ? $acaoId : null, (int) $u['id'], $token);
        elseif ($publica) notificar_interacao($db, (int) $chamado['id'], $acaoId, (int) $u['id']);
    }
    tocar_chamado((int) $chamado['id']);
    $db->commit();

    responder(['sucesso' => true, 'acao_id' => $acaoId]);
} catch (InvalidArgumentException $e) {
    if ($db->inTransaction()) $db->rollBack();
    responder(['erro' => $e->getMessage()], 422);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao gravar a ação');
}
