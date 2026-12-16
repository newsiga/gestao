<?php
/**
 * Inclui ou altera um usuário (POST, admin): id (vazio = novo), tipo, nome, email,
 * empresa_id e departamento_id (cliente), ve_chamados_empresa, equipes[] (equipe),
 * status, senha (opcional; mínimo 10 caracteres; vazia mantém a atual), assinatura (equipe).
 * Senha em branco é permitida: o admin envia o link de primeiro acesso (enviar-acesso.php).
 */
$PERFIL_API = 'admin';
require_once __DIR__ . '/api.php';
exigir_post();

$id = post_int('id');
$tipo = post_opcao('tipo', ['cliente', 'consultor', 'admin']);
$nome = post_texto('nome', 150);
$email = strtolower((string) post_texto('email', 190));
$status = post_opcao('status', ['ativo', 'bloqueado']) ?? 'ativo';
$senha = (string) ($_POST['senha'] ?? '');
$empresaId = $tipo === 'cliente' ? post_int('empresa_id') : null;
$deptoId = $tipo === 'cliente' ? post_int('departamento_id') : null;
$veEmpresa = $tipo === 'cliente' ? post_bool('ve_chamados_empresa') : 0;
// Assinatura copiada do e-mail (HTML), limpa antes de gravar
// Chega em base64 (assinatura_b64): o firewall da hospedagem recusa formulário com código HTML
$assinaturaBruta = base64_decode((string) ($_POST['assinatura_b64'] ?? ''), true);
if ($assinaturaBruta === false || !mb_check_encoding($assinaturaBruta, 'UTF-8')) $assinaturaBruta = '';
$assinatura = $tipo !== 'cliente' ? assinatura_html(str_replace("\r\n", "\n", $assinaturaBruta)) : '';
if (trim(strip_tags($assinatura, '<img>')) === '') $assinatura = '';
$equipes = $tipo !== 'cliente' ? array_filter(array_map('intval', (array) ($_POST['equipes'] ?? []))) : [];

$erros = [];
if (!$tipo) $erros[] = 'Escolha o tipo.';
if (!$nome) $erros[] = 'Informe o nome.';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $erros[] = 'E-mail inválido.';
if ($tipo === 'cliente' && !$empresaId) $erros[] = 'Cliente precisa de empresa.';
if ($senha !== '' && mb_strlen($senha) < 10) $erros[] = 'A senha precisa de pelo menos 10 caracteres.';
if ($id && $id === (int) usuario()['id'] && ($status !== 'ativo' || $tipo !== 'admin')) $erros[] = 'Você não pode bloquear nem rebaixar o próprio usuário.';
if ($erros) responder(['erro' => implode(' ', $erros)], 422);

try {
    $db = getDb();
    if ($deptoId) {
        $st = $db->prepare('SELECT 1 FROM departamentos WHERE id = ? AND empresa_id = ?');
        $st->execute([$deptoId, $empresaId]);
        if (!$st->fetchColumn()) responder(['erro' => 'O departamento não é dessa empresa.'], 422);
    }

    $db->beginTransaction();
    $campos = ['tipo' => $tipo, 'nome' => $nome, 'email' => $email, 'empresa_id' => $empresaId,
               'departamento_id' => $deptoId, 've_chamados_empresa' => $veEmpresa, 'status' => $status,
               'assinatura' => $assinatura !== '' ? $assinatura : null];
    if ($senha !== '') $campos['senha_hash'] = password_hash($senha, PASSWORD_DEFAULT);

    if ($id) {
        $sets = implode(', ', array_map(fn($c) => "$c = ?", array_keys($campos)));
        $db->prepare("UPDATE usuarios SET $sets WHERE id = ?")->execute([...array_values($campos), $id]);
    } else {
        $cols = implode(', ', array_keys($campos));
        $db->prepare("INSERT INTO usuarios ($cols) VALUES (" . implode(', ', array_fill(0, count($campos), '?')) . ')')->execute(array_values($campos));
        $id = (int) $db->lastInsertId();
    }

    $db->prepare('DELETE FROM usuario_equipes WHERE usuario_id = ?')->execute([$id]);
    $ins = $db->prepare('INSERT INTO usuario_equipes (usuario_id, equipe_id) VALUES (?, ?)');
    foreach (array_unique($equipes) as $eq) $ins->execute([$id, $eq]);

    $db->commit();
    responder(['sucesso' => true, 'id' => $id]);
} catch (PDOException $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    if ($e->getCode() === '23000') responder(['erro' => 'Já existe um usuário com esse e-mail.'], 422);
    falha($e, 'Falha ao salvar o usuário');
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao salvar o usuário');
}
