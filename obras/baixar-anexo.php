<?php
/** Abre um comprovante (GET id). Só para quem fez login; o arquivo nunca fica exposto na pasta pública. */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/anexos.php';

if (!esta_logado()) {
    http_response_code(401);
    exit('Faça login para ver o comprovante.');
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(422);
    exit('Comprovante inválido.');
}

try {
    $st = getDb()->prepare('SELECT nome_original, arquivo, tipo FROM anexos WHERE id = ?');
    $st->execute([$id]);
    $anexo = $st->fetch();
    $caminho = $anexo ? caminho_anexo($anexo['arquivo']) : '';
    if (!$anexo || !is_file($caminho)) {
        http_response_code(404);
        exit('Comprovante não encontrado.');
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
    exit('Falha ao abrir o comprovante.');
}
