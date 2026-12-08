<?php
/**
 * Base comum dos endpoints JSON (listar-*, salvar-*, excluir-*): exige
 * login, define o cabeçalho JSON e traz os helpers de leitura do POST.
 */

require_once __DIR__ . '/auth.php';
require_login_api();

header('Content-Type: application/json; charset=utf-8');

function responder(array $dados, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

function exigir_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        responder(['erro' => 'Método não permitido'], 405);
    }
}

/** Texto do POST; vazio vira null. */
function post_texto(string $campo): ?string
{
    $v = trim((string) ($_POST[$campo] ?? ''));
    return $v === '' ? null : $v;
}

/** Inteiro do POST; vazio ou inválido vira null. */
function post_int(string $campo): ?int
{
    $v = filter_var($_POST[$campo] ?? '', FILTER_VALIDATE_INT);
    return $v === false ? null : $v;
}

/** Decimal do POST. Aceita "1234.56" e "1.234,56"; vazio vira null. */
function post_decimal(string $campo): ?float
{
    $v = trim((string) ($_POST[$campo] ?? ''));
    if ($v === '') return null;
    if (strpos($v, ',') !== false) {
        $v = str_replace(['.', ','], ['', '.'], $v);
    }
    return is_numeric($v) ? round((float) $v, 2) : null;
}

/** Data AAAA-MM-DD do POST; vazia ou inválida vira null. */
function post_data(string $campo): ?string
{
    $v = trim((string) ($_POST[$campo] ?? ''));
    $d = DateTime::createFromFormat('Y-m-d', $v);
    return ($d && $d->format('Y-m-d') === $v) ? $v : null;
}

/** Valor do POST que precisa estar numa lista; senão null. */
function post_opcao(string $campo, array $validas): ?string
{
    $v = $_POST[$campo] ?? '';
    return in_array($v, $validas, true) ? $v : null;
}

function falha(Throwable $e, string $msg): void
{
    responder(['erro' => $msg, 'detalhe' => $e->getMessage()], 500);
}
