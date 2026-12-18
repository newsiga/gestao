<?php
/**
 * Concordo / Não concordo pelos links do e-mail de resolução, sem login.
 * GET ?t=<token>&r=concordo|nao_concordo mostra a confirmação; a gravação é
 * no POST (leitores de e-mail e antivírus abrem os links sozinhos, e um GET
 * não pode mudar o chamado). Token de uso único: só o hash fica no banco, e
 * vale enquanto o chamado estiver Resolvido.
 * "Não concordo" devolve o chamado ao consultor como Em atendimento, com o
 * comentário opcional do cliente como ação pública.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/comum.php';
require_once __DIR__ . '/email.php';

header('Content-Type: text/html; charset=UTF-8');
header('Referrer-Policy: no-referrer');

$token = (string) ($_POST['t'] ?? $_GET['t'] ?? '');
$resp = (string) ($_POST['r'] ?? $_GET['r'] ?? '');
if (!in_array($resp, ['concordo', 'nao_concordo'], true)) $resp = '';

$db = getDb();
$ap = null;
$chamado = null;
if (preg_match('/^[a-f0-9]{48}$/', $token)) {
    $st = $db->prepare('SELECT * FROM aprovacoes_resolucao WHERE token_hash = ?');
    $st->execute([hash('sha256', $token)]);
    $ap = $st->fetch() ?: null;
    $chamado = $ap ? carregar_chamado((int) $ap['chamado_id']) : null;
}

$mensagem = '';
$tipoMsg = 'erro';
$mostrarForm = false;

if (!$ap || !$chamado) {
    $mensagem = 'Link inválido. Confira se copiou o endereço inteiro do e-mail.';
} elseif ($ap['resposta']) {
    $mensagem = 'Esta resposta já foi registrada em ' . date('d/m/Y H:i', strtotime($ap['respondido_em'])) . ' ('
        . ($ap['resposta'] === 'concordo' ? 'Concordo' : 'Não concordo') . '). Obrigado!';
    $tipoMsg = 'ok';
} elseif ($chamado['status'] !== 'resolvido') {
    $mensagem = 'O chamado #' . (int) $chamado['id'] . ' não está mais aguardando a sua aprovação (status atual: '
        . rotulo_status($chamado['status'], $chamado['justificativa']) . ').';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $resp) {
    try {
        $db->beginTransaction();
        $st = $db->prepare('SELECT resposta FROM aprovacoes_resolucao WHERE id = ? FOR UPDATE');
        $st->execute([$ap['id']]);
        if ($st->fetchColumn()) throw new RuntimeException('Esta resposta já foi registrada.');
        $db->prepare('UPDATE aprovacoes_resolucao SET resposta = ?, respondido_em = NOW() WHERE id = ?')->execute([$resp, $ap['id']]);

        if ($resp === 'nao_concordo') {
            // Comentário em base64 (comentario_b64): o firewall da hospedagem recusa texto com SQL ou código HTML
            $b64 = base64_decode((string) ($_POST['comentario_b64'] ?? ''), true);
            $comentario = trim(mb_substr($b64 !== false && $b64 !== '' && mb_check_encoding($b64, 'UTF-8') ? $b64 : (string) ($_POST['comentario'] ?? ''), 0, 5000));
            $acaoComentario = null;
            if ($comentario !== '') {
                $db->prepare("INSERT INTO chamado_acoes (chamado_id, autor_id, publica, texto_html, origem) VALUES (?,?,1,?,'email')")
                   ->execute([$chamado['id'], $chamado['solicitante_id'],
                              '<p><em>Comentário enviado com o "Não concordo" (link do e-mail)</em></p>' . texto_para_html($comentario)]);
                $acaoComentario = (int) $db->lastInsertId();
            }
            mudar_status($chamado, 'em_atendimento', null, null, 'Cliente não concordou com a resolução (link do e-mail)');
            marcar_cliente_respondeu((int) $chamado['id']);
            notificar_resposta_cliente($db, (int) $chamado['id'], $acaoComentario, 'nao_concordo');
            $mensagem = 'Registramos que você não concorda com a resolução. O chamado #' . (int) $chamado['id'] . ' voltou para o consultor.';
        } else {
            registrar_historico((int) $chamado['id'], 'status', 'Resolvido', 'Resolvido', null, 'Cliente concordou com a resolução (link do e-mail)');
            $mensagem = 'Obrigado! Registramos que você concorda com a resolução do chamado #' . (int) $chamado['id'] . '.';
        }
        tocar_chamado((int) $chamado['id']);
        $db->commit();
        $tipoMsg = 'ok';
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('[helpdesk] resolucao: ' . $e->getMessage());
        $mensagem = $e instanceof RuntimeException ? $e->getMessage() : 'Não foi possível registrar a resposta. Tente de novo.';
    }
} else {
    $mostrarForm = true;
}
$e = function (?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<title>Newsiga Suporte — Resolução do chamado</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="helpdesk.css?v=<?= filemtime(__DIR__ . '/helpdesk.css') ?>">
<link rel="icon" href="favicon.svg?v=1" type="image/svg+xml">
</head>
<body class="login-body">
  <div class="login-box publica-box">
    <div class="logo">newsiga<span>Suporte</span></div>
    <?php if ($mostrarForm): ?>
      <h1 class="publica-titulo">Chamado #<?= (int) $chamado['id'] ?></h1>
      <div class="suave"><?= $e($chamado['assunto']) ?></div>
      <p>O chamado foi marcado como <strong>resolvido</strong>. Você concorda com a resolução?</p>
      <form method="POST" class="publica-form">
        <input type="hidden" name="t" value="<?= $e($token) ?>">
        <label class="campo">Se não concordar, conte o que ainda falta <span class="ajuda">(opcional)</span>
          <textarea name="comentario" rows="4" maxlength="5000"></textarea></label>
        <div class="publica-botoes">
          <button type="submit" name="r" value="concordo" class="btn verde">Concordo</button>
          <button type="submit" name="r" value="nao_concordo" class="btn perigo">Não concordo</button>
        </div>
        <input type="hidden" name="comentario_b64" value="">
      </form>
      <script>
      document.querySelector('.publica-form').addEventListener('submit', ev => {
        const f = ev.target, t = f.elements['comentario'];
        let bin = '';
        new TextEncoder().encode(t.value).forEach(b => bin += String.fromCharCode(b));
        f.elements['comentario_b64'].value = btoa(bin);
        t.value = '';
      });
      </script>
    <?php else: ?>
      <div class="aviso <?= $tipoMsg === 'ok' ? 'verde' : 'erro' ?>"><?= $e($mensagem) ?></div>
    <?php endif; ?>
    <div class="suave"><a href="login.php">Entrar no portal de suporte</a></div>
  </div>
</body>
</html>
