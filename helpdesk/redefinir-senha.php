<?php
/**
 * Criar ou redefinir a senha pelo link do e-mail (esqueci a senha ou primeiro acesso).
 * Mínimo de 10 caracteres, como no cadastro. Depois de gravar, o link deixa de valer.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/comum.php';
require_once __DIR__ . '/senha-tokens.php';
require_once __DIR__ . '/tela-publica.php';

header('Referrer-Policy: no-referrer');
$token = (string) ($_POST['t'] ?? $_GET['t'] ?? '');
$db = getDb();
$t = token_senha_valido($db, $token);
$erro = '';
$feito = false;

if ($t && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $senha = (string) ($_POST['senha'] ?? '');
    $conf = (string) ($_POST['confirmacao'] ?? '');
    if (!csrf_valido()) $erro = 'Sessão expirada. Tente de novo.';
    elseif (mb_strlen($senha) < 10) $erro = 'A senha precisa de pelo menos 10 caracteres.';
    elseif ($senha !== $conf) $erro = 'A confirmação não confere com a senha.';
    else {
        try {
            $db->beginTransaction();
            $st = $db->prepare('UPDATE senha_tokens SET usado_em = NOW() WHERE id = ? AND usado_em IS NULL');
            $st->execute([$t['token_id']]);
            if (!$st->rowCount()) throw new RuntimeException('Link já usado.');
            $db->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')->execute([password_hash($senha, PASSWORD_DEFAULT), $t['id']]);
            $db->commit();
            $feito = true;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('[helpdesk] redefinir-senha: ' . $e->getMessage());
            $erro = 'Não foi possível gravar a senha. Peça um novo link.';
        }
    }
}
$primeiro = $t && $t['token_tipo'] === 'acesso';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<title>Newsiga Helpdesk — <?= $primeiro ? 'Criar senha' : 'Nova senha' ?></title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="helpdesk.css?v=<?= filemtime(__DIR__ . '/helpdesk.css') ?>">
<link rel="icon" href="favicon.svg?v=1" type="image/svg+xml">
</head>
<body class="login-body login-split">
<div class="login-tela">
  <?php marca_publica(); ?>
  <form class="login-box" method="POST">
    <?php if ($feito): ?>
      <div class="aviso verde">Senha gravada. Agora é só entrar com o seu e-mail e a nova senha.</div>
      <a class="btn" href="login.php">Entrar</a>
    <?php elseif (!$t): ?>
      <div class="aviso erro">Este link não vale mais: já foi usado, passou do prazo ou está incompleto.</div>
      <a class="btn" href="esqueci-senha.php">Pedir um novo link</a>
    <?php else: ?>
      <div><h2 class="login-titulo"><?= $primeiro ? 'Crie sua senha' : 'Crie uma nova senha' ?></h2>
        <div class="suave"><?= htmlspecialchars($t['nome']) ?> · <?= htmlspecialchars($t['email']) ?></div></div>
      <?php if ($erro): ?><div class="aviso erro"><?= htmlspecialchars($erro) ?></div><?php endif; ?>
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
      <input type="hidden" name="t" value="<?= htmlspecialchars($token) ?>">
      <input type="hidden" name="username" value="<?= htmlspecialchars($t['email']) ?>" autocomplete="username">
      <label class="campo">Senha <span class="ajuda">Mínimo 10 caracteres.</span><input type="password" name="senha" minlength="10" required autofocus autocomplete="new-password"></label>
      <label class="campo">Confirme a senha<input type="password" name="confirmacao" minlength="10" required autocomplete="new-password"></label>
      <button type="submit" class="btn">Gravar senha</button>
    <?php endif; ?>
  </form>
</div>
<?php mostrar_senha_js(); ?>
</body>
</html>
