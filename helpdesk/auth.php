<?php
/**
 * Login do Helpdesk. Usuários na tabela usuarios: clientes (com empresa)
 * e equipe Newsiga (consultor ou admin). A sessão guarda só o id; os dados
 * são relidos do banco a cada requisição, para um bloqueio valer na hora.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_name('helpdesk_sessao');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/db.php';

const SESSAO_INATIVA_MAX = 8 * 3600; // 8 horas sem uso

/** Usuário logado (linha de usuarios) ou null. */
function usuario(): ?array
{
    static $u = false;
    if ($u !== false) return $u;

    $u = null;
    $id = $_SESSION['helpdesk_usuario_id'] ?? null;
    if (!$id) return null;

    if (time() - (int) ($_SESSION['helpdesk_ultimo_uso'] ?? 0) > SESSAO_INATIVA_MAX) {
        encerrar_sessao();
        return null;
    }
    $_SESSION['helpdesk_ultimo_uso'] = time();

    $st = getDb()->prepare("SELECT id, tipo, empresa_id, departamento_id, nome, email, ve_chamados_empresa
                            FROM usuarios WHERE id = ? AND status = 'ativo'");
    $st->execute([$id]);
    $u = $st->fetch() ?: null;
    if (!$u) encerrar_sessao();
    return $u;
}

function encerrar_sessao(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
}

function esta_logado(): bool
{
    return usuario() !== null;
}

function eh_equipe(): bool
{
    $u = usuario();
    return $u && in_array($u['tipo'], ['consultor', 'admin'], true);
}

function eh_admin(): bool
{
    $u = usuario();
    return $u && $u['tipo'] === 'admin';
}

/** Página HTML: exige login; com $perfil = 'equipe' ou 'admin', exige o perfil. */
function require_login(?string $perfil = null): void
{
    header('Content-Type: text/html; charset=UTF-8');

    if (!esta_logado()) {
        $destino = $_SERVER['REQUEST_URI'] ?? '';
        header('Location: /login.php?voltar=' . urlencode($destino));
        exit;
    }
    if (($perfil === 'equipe' && !eh_equipe()) || ($perfil === 'admin' && !eh_admin())) {
        header('Location: /index.php');
        exit;
    }
}

/** Endpoint JSON: mesmo controle, respondendo 401/403 em JSON. */
function require_login_api(?string $perfil = null): void
{
    $negar = function (int $status, string $msg): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['erro' => $msg], JSON_UNESCAPED_UNICODE);
        exit;
    };
    if (!esta_logado()) $negar(401, 'Não autenticado. Faça login novamente.');
    if (($perfil === 'equipe' && !eh_equipe()) || ($perfil === 'admin' && !eh_admin())) {
        $negar(403, 'Sem permissão.');
    }
}

/** Token CSRF da sessão (enviado pelo JS no cabeçalho X-CSRF). */
function csrf_token(): string
{
    if (empty($_SESSION['helpdesk_csrf'])) {
        $_SESSION['helpdesk_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['helpdesk_csrf'];
}

function csrf_valido(): bool
{
    $enviado = $_SERVER['HTTP_X_CSRF'] ?? ($_POST['csrf'] ?? '');
    return is_string($enviado) && hash_equals(csrf_token(), $enviado);
}

/** Página inicial de cada perfil. */
function pagina_inicial(): string
{
    return eh_equipe() ? '/equipe-painel.php' : '/cliente-painel.php';
}
