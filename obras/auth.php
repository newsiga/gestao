<?php
/**
 * Login do sistema de Obras. Mesmo modelo do CRM, mas com mais de um
 * usuário (Felipe e Paulinho), definidos em OBRAS_USUARIOS no
 * config-obras.php. O usuário logado é gravado em lancado_por.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_name('obras_sessao');
    session_start();
}

require_once __DIR__ . '/db.php';

function require_login(): void
{
    header('Content-Type: text/html; charset=UTF-8');

    if (empty($_SESSION['obras_usuario'])) {
        $destino = $_SERVER['REQUEST_URI'] ?? '';
        header('Location: /login.php?voltar=' . urlencode($destino));
        exit;
    }
}

function require_login_api(): void
{
    if (empty($_SESSION['obras_usuario'])) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['erro' => 'Não autenticado. Faça login novamente.']);
        exit;
    }
}

function esta_logado(): bool
{
    return !empty($_SESSION['obras_usuario']);
}

function usuario_atual(): string
{
    return $_SESSION['obras_usuario'] ?? '';
}

function nome_usuario_atual(): string
{
    $u = usuario_atual();
    return OBRAS_USUARIOS[$u]['nome'] ?? $u;
}
