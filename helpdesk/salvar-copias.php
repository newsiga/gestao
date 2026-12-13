<?php
/**
 * Altera os e-mails em cópia de um chamado (POST: chamado_id, copias). A lista enviada
 * substitui a atual. Cliente e equipe (Felipe, 13/12/2026: ticket extenso que passa a
 * envolver outros colaboradores). Cliente: enquanto o chamado aceita resposta (não
 * fechado nem cancelado); equipe: enquanto é editável (Novo, Em atendimento, Aguardando).
 * Quem está em cópia recebe os e-mails do chamado e pode responder por e-mail.
 * A troca fica registrada como ação interna do sistema (a equipe vê quem mudou o quê).
 */
require_once __DIR__ . '/api.php';
exigir_post();

$u = usuario();
$chamado = ($id = post_int('chamado_id')) ? carregar_chamado($id) : null;
if (!$chamado || !pode_ver_chamado($chamado)) responder(['erro' => 'Chamado não encontrado.'], 404);
if (eh_equipe()) exigir_editavel($chamado);
elseif (in_array($chamado['status'], ['fechado', 'cancelado'], true)) responder(['erro' => 'Este chamado já foi encerrado.'], 422);

$erros = [];
$copias = ler_copias((string) ($_POST['copias'] ?? ''), $erros);
if ($erros) responder(['erro' => implode(' ', $erros)], 422);

try {
    $db = getDb();
    $st = $db->prepare('SELECT email FROM chamado_copias WHERE chamado_id = ? ORDER BY id');
    $st->execute([$id]);
    $antes = array_map('strtolower', $st->fetchAll(PDO::FETCH_COLUMN));
    $incluidos = array_values(array_diff($copias, $antes));
    $retirados = array_values(array_diff($antes, $copias));
    if (!$incluidos && !$retirados) responder(['sucesso' => true, 'copias' => $antes]);

    $db->beginTransaction();
    $db->prepare('DELETE FROM chamado_copias WHERE chamado_id = ?')->execute([$id]);
    $ins = $db->prepare('INSERT INTO chamado_copias (chamado_id, email, usuario_id) VALUES (?, ?, (SELECT id FROM usuarios WHERE email = ? LIMIT 1))');
    foreach ($copias as $email) $ins->execute([$id, $email, $email]);
    $nota = '<p><em>Cópias alteradas por ' . htmlspecialchars($u['nome']) . '.</em>'
        . ($incluidos ? '<br>Incluídos: ' . htmlspecialchars(implode(', ', $incluidos)) : '')
        . ($retirados ? '<br>Retirados: ' . htmlspecialchars(implode(', ', $retirados)) : '') . '</p>';
    $db->prepare("INSERT INTO chamado_acoes (chamado_id, autor_id, publica, texto_html, origem) VALUES (?, NULL, 0, ?, 'sistema')")
       ->execute([$id, $nota]);
    $db->commit();
    responder(['sucesso' => true, 'copias' => $copias]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao alterar as cópias');
}
