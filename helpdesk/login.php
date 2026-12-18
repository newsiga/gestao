<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/tela-publica.php';

$erro = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $senha = (string) ($_POST['senha'] ?? '');

    // Freio simples contra tentativa em massa: 5 erros seguidos na sessão = espera de 30 s
    $tentativas = (int) ($_SESSION['helpdesk_login_erros'] ?? 0);
    if ($tentativas >= 5 && time() - (int) ($_SESSION['helpdesk_login_ultimo_erro'] ?? 0) < 30) {
        $erro = 'Muitas tentativas. Aguarde 30 segundos e tente de novo.';
    } else {
        $st = getDb()->prepare("SELECT id, senha_hash FROM usuarios WHERE email = ? AND status = 'ativo'");
        $st->execute([$email]);
        $u = $st->fetch();

        if ($u && $u['senha_hash'] && password_verify($senha, $u['senha_hash'])) {
            session_regenerate_id(true);
            $_SESSION = [
                'helpdesk_usuario_id' => (int) $u['id'],
                'helpdesk_ultimo_uso' => time(),
            ];
            getDb()->prepare('UPDATE usuarios SET ultimo_login_em = NOW() WHERE id = ?')->execute([$u['id']]);

            $voltar = (string) ($_GET['voltar'] ?? '');
            if (!preg_match('#^/[a-zA-Z0-9_\-./?=&%]*$#', $voltar) || strpos($voltar, '//') !== false) {
                $voltar = pagina_inicial();
            }
            header('Location: ' . $voltar);
            exit;
        }
        $_SESSION['helpdesk_login_erros'] = $tentativas + 1;
        $_SESSION['helpdesk_login_ultimo_erro'] = time();
        usleep(500000);
        $erro = 'E-mail ou senha incorretos.';
    }
}

if (esta_logado()) {
    header('Location: ' . pagina_inicial());
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Newsiga Helpdesk — Login</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="helpdesk.css?v=<?= filemtime(__DIR__ . '/helpdesk.css') ?>">
<link rel="icon" href="favicon.svg?v=1" type="image/svg+xml">
</head>
<body class="login-body login-split">
<div class="login-tela">
  <?php marca_publica(); ?>
  <form class="login-box" method="POST">
    <div><h2 class="login-titulo">Entrar</h2>
      <div class="suave">Use o seu e-mail e a senha criada pelo link do e-mail de acesso.</div></div>
    <?php if ($erro): ?><div class="aviso erro"><?= htmlspecialchars($erro) ?></div><?php endif; ?>
    <label class="campo">E-mail<input type="email" name="email" value="<?= htmlspecialchars($email) ?>" required autofocus autocomplete="username"></label>
    <label class="campo">Senha<input type="password" name="senha" required autocomplete="current-password"></label>
    <button type="submit" class="btn">Entrar</button>
    <div class="suave login-links"><a href="esqueci-senha.php">Esqueci a senha</a> · <a href="como-usar.php">Como usar o portal</a></div>
  </form>
</div>
<?php mostrar_senha_js(); ?>
</body>
</html>
