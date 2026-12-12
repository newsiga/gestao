<?php
/**
 * Base comum dos endpoints JSON (listar-*, salvar-*, ...): exige login,
 * define o cabeçalho JSON e traz os helpers de leitura do POST.
 * Defina $PERFIL_API = 'equipe' ou 'admin' antes do require para restringir.
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/comum.php';
require_login_api($PERFIL_API ?? null);

header('Content-Type: application/json; charset=utf-8');

function responder(array $dados, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Exige POST com token CSRF válido. */
function exigir_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        responder(['erro' => 'Método não permitido'], 405);
    }
    if (!csrf_valido()) {
        responder(['erro' => 'Sessão expirada. Recarregue a página.'], 419);
    }
}

/** Texto do POST; vazio vira null. */
function post_texto(string $campo, int $max = 0): ?string
{
    $v = trim((string) ($_POST[$campo] ?? ''));
    if ($v === '') return null;
    return $max > 0 ? mb_substr($v, 0, $max) : $v;
}

/** Inteiro do POST; vazio ou inválido vira null. */
function post_int(string $campo): ?int
{
    $v = filter_var($_POST[$campo] ?? '', FILTER_VALIDATE_INT);
    return $v === false ? null : $v;
}

/** 1/0 do POST (checkbox). */
function post_bool(string $campo): int
{
    return in_array($_POST[$campo] ?? '', ['1', 'true', 'on'], true) ? 1 : 0;
}

/** Valor do POST que precisa estar numa lista; senão null. */
function post_opcao(string $campo, array $validas): ?string
{
    $v = $_POST[$campo] ?? '';
    return in_array($v, $validas, true) ? $v : null;
}

/** Inteiro do GET; vazio ou inválido vira null. */
function get_int(string $campo): ?int
{
    $v = filter_input(INPUT_GET, $campo, FILTER_VALIDATE_INT);
    return $v === false || $v === null ? null : $v;
}

function falha(Throwable $e, string $msg): void
{
    error_log('[helpdesk] ' . $msg . ': ' . $e->getMessage());
    // Detalhe técnico só para a equipe; o cliente vê só a mensagem
    responder(eh_equipe() ? ['erro' => $msg, 'detalhe' => $e->getMessage()] : ['erro' => $msg], 500);
}
