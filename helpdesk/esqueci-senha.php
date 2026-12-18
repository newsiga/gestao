<?php
/**
 * "Esqueci a senha": envia um link de 1 hora para o e-mail cadastrado.
 * A resposta é sempre a mesma, exista ou não o e-mail (não revela quem tem cadastro).
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/comum.php';
require_once __DIR__ . '/senha-tokens.php';

if (esta_logado()) { header('Location: ' . pagina_inicial()); exit; }

$enviado = false;
$erro = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    // Freio por sessão: um pedido a cada 30 s
    if (time() - (int) ($_SESSION['helpdesk_esqueci_ultimo'] ?? 0) < 30) {
        $erro = 'Aguarde alguns segundos antes de pedir de novo.';
    } elseif (!csrf_valido()) {
        $erro = 'Sessão expirada. Tente de novo.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'Informe um e-mail válido.';
    } else {
        $_SESSION['helpdesk_esqueci_ultimo'] = time();
        try {
            $db = getDb();
            $st = $db->prepare("SELECT id, nome, email FROM usuarios WHERE email = ? AND status = 'ativo'");
            $st->execute([$email]);
            if ($u = $st->fetch()) {
                $db->beginTransaction();
                criar_link_senha($db, $u, 'senha');
                $db->commit();
            }
            $enviado = true;
        } catch (Throwable $e) {
            if (isset($db) && $db->inTransaction()) $db->rollBack();
            error_log('[helpdesk] esqueci-senha: ' . $e->getMessage());
            $erro = 'Não foi possível processar o pedido agora. Tente de novo em alguns minutos.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Newsiga Helpdesk — Esqueci a senha</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="helpdesk.css?v=<?= filemtime(__DIR__ . '/helpdesk.css') ?>">
<link rel="icon" href="favicon.svg?v=1" type="image/svg+xml">
</head>
<body class="login-body">
  <form class="login-box" method="POST">
    <div class="logo">newsiga<span>Suporte</span></div>
    <?php if ($enviado): ?>
      <div class="aviso verde">Se este e-mail estiver cadastrado, você vai receber em instantes um link para criar uma nova senha. O link vale por 1 hora.</div>
      <div class="suave">Não chegou? Confira a caixa de spam.</div>
    <?php else: ?>
      <div class="suave">Informe o e-mail de acesso. Enviaremos um link para você criar uma nova senha.</div>
      <?php if ($erro): ?><div class="aviso erro"><?= htmlspecialchars($erro) ?></div><?php endif; ?>
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
      <label class="campo">E-mail<input type="email" name="email" value="<?= htmlspecialchars($email) ?>" required autofocus autocomplete="username"></label>
      <button type="submit" class="btn">Enviar link</button>
    <?php endif; ?>
    <div class="suave"><a href="login.php">Voltar ao login</a></div>
  </form>
</body>
</html>
