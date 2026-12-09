<?php
/** Abre a foto ou PDF de um orçamento (GET id). Só para quem fez login. */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/anexos.php';

if (!esta_logado()) {
    http_response_code(401);
    exit('Faça login para ver o orçamento.');
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(422);
    exit('Arquivo inválido.');
}

try {
    $st = getDb()->prepare('SELECT nome_original, arquivo, tipo FROM cotacao_anexos WHERE id = ?');
    $st->execute([$id]);
    $anexo = $st->fetch();
    $caminho = $anexo ? caminho_anexo($anexo['arquivo']) : '';
    if (!$anexo || !is_file($caminho)) {
        http_response_code(404);
        exit('Arquivo não encontrado.');
    }

    $nome = preg_replace('/[^\w.\- ]/u', '_', $anexo['nome_original']);
    header('Content-Type: ' . $anexo['tipo']);
    header('Content-Length: ' . filesize($caminho));
    header('Content-Disposition: inline; filename="' . $nome . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=3600');
    readfile($caminho);
} catch (Throwable $e) {
    http_response_code(500);
    exit('Falha ao abrir o arquivo.');
}
