<?php
/**
 * Abre um chamado. POST multipart: assunto, mensagem, servico_id, categoria_id,
 * copias (e-mails separados por vírgula ou linha), arquivos[].
 * A equipe pode abrir em nome de um cliente: solicitante_id obrigatório.
 */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/anexos.php';
require_once __DIR__ . '/email.php';
exigir_post();

$u = usuario();
$assunto = post_texto('assunto', 255);
$mensagem = post_texto('mensagem');
$servicoId = post_int('servico_id');
$categoriaId = post_int('categoria_id');

$erros = [];
if (!$assunto) $erros[] = 'Informe o assunto.';
if (!$mensagem) $erros[] = 'Descreva o problema na mensagem.';
if (!$servicoId) $erros[] = 'Escolha o serviço.';
if (!$categoriaId) $erros[] = 'Escolha a categoria.';

// E-mails em cópia: válidos, sem repetição, no máximo 10
$copias = [];
foreach (preg_split('/[\s,;]+/', (string) ($_POST['copias'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $email) {
    $email = strtolower($email);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $erros[] = "E-mail em cópia inválido: $email"; continue; }
    $copias[$email] = true;
}
if (count($copias) > 10) $erros[] = 'No máximo 10 pessoas em cópia.';

try {
    $db = getDb();

    // Solicitante: o próprio cliente, ou o escolhido pela equipe
    if (eh_equipe()) {
        $st = $db->prepare("SELECT id, empresa_id, departamento_id FROM usuarios WHERE id = ? AND tipo = 'cliente' AND status = 'ativo'");
        $st->execute([post_int('solicitante_id')]);
        $solic = $st->fetch();
        if (!$solic) $erros[] = 'Escolha o cliente solicitante.';
    } else {
        $solic = ['id' => $u['id'], 'empresa_id' => $u['empresa_id'], 'departamento_id' => $u['departamento_id']];
        if (!$solic['empresa_id']) $erros[] = 'Seu usuário não está ligado a uma empresa. Fale com a Newsiga.';
    }

    try {
        $arquivos = validar_uploads();
    } catch (InvalidArgumentException $e) {
        $erros[] = $e->getMessage();
    }
    if ($erros) responder(['erro' => implode(' ', $erros)], 422);

    $st = $db->prepare('SELECT id FROM servicos WHERE id = ? AND ativo = 1');
    $st->execute([$servicoId]);
    $servico = $st->fetch();
    if (!$servico) responder(['erro' => 'Serviço inválido.'], 422);

    $db->beginTransaction();
    $db->prepare("INSERT INTO chamados (empresa_id, departamento_id, solicitante_id, assunto, servico_id, categoria_id,
                  token_resposta, origem, ultima_acao_em) VALUES (?,?,?,?,?,?,?,?,NOW())")
       ->execute([$solic['empresa_id'], $solic['departamento_id'], $solic['id'], $assunto, $servicoId, $categoriaId,
                  novo_token_resposta(), eh_equipe() ? 'equipe' : 'portal']);
    $chamadoId = (int) $db->lastInsertId();

    $db->prepare("INSERT INTO chamado_acoes (chamado_id, autor_id, publica, texto_html, origem) VALUES (?,?,1,?,?)")
       ->execute([$chamadoId, $u['id'], texto_para_html($mensagem), eh_equipe() ? 'equipe' : 'portal']);
    $acaoId = (int) $db->lastInsertId();

    $insCopia = $db->prepare('INSERT INTO chamado_copias (chamado_id, email, usuario_id) VALUES (?, ?, (SELECT id FROM usuarios WHERE email = ? LIMIT 1))');
    foreach (array_keys($copias) as $email) $insCopia->execute([$chamadoId, $email, $email]);

    registrar_historico($chamadoId, 'status', null, 'Novo', (int) $u['id'], eh_equipe() ? 'Aberto pela equipe' : 'Aberto pelo portal');
    gravar_anexos($db, $acaoId, $arquivos);
    // E-mail "chamado registrado" para solicitante e cópias (entra na fila, junto com o chamado)
    notificar_registrado($db, $chamadoId, $acaoId);
    $db->commit();

    responder(['sucesso' => true, 'id' => $chamadoId]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao abrir o chamado');
}
