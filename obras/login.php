<?php
require_once __DIR__ . '/auth.php';

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario = strtolower(trim($_POST['usuario'] ?? ''));
    $senha = $_POST['senha'] ?? '';
    $usuarios = defined('OBRAS_USUARIOS') ? OBRAS_USUARIOS : [];

    if (isset($usuarios[$usuario]) && password_verify($senha, $usuarios[$usuario]['hash'])) {
        session_regenerate_id(true);
        $_SESSION['obras_usuario'] = $usuario;
        $voltar = $_GET['voltar'] ?? '/obras-painel.php';
        if (!preg_match('#^/[a-zA-Z0-9_\-./?=&]*$#', $voltar) || strpos($voltar, '//') !== false) {
            $voltar = '/obras-painel.php';
        }
        header('Location: ' . $voltar);
        exit;
    }
    $erro = 'Usuário ou senha incorretos.';
}

if (esta_logado()) {
    header('Location: /obras-painel.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GV Construções — Login</title>
<link rel="stylesheet" href="obras.css?v=<?= filemtime(__DIR__ . '/obras.css') ?>">
</head>
<body class="login-body">
  <div class="login-box">
    <div class="logo">GV Construções<span>obras</span></div>
    <div class="sub">Acesso restrito aos sócios.</div>
    <?php if ($erro): ?><div class="erro"><?= htmlspecialchars($erro) ?></div><?php endif; ?>
    <form method="POST">
      <div class="field"><label>Usuário</label><input type="text" name="usuario" required autofocus autocapitalize="none"></div>
      <div class="field"><label>Senha</label><input type="password" name="senha" required></div>
      <button type="submit" class="btn btn-full">Entrar</button>
    </form>
  </div>
</body>
</html>
