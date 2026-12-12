<?php
/** Abre um anexo (GET id). Exige login e permissão de ver o chamado; ação interna só para a equipe. */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/comum.php';
require_once __DIR__ . '/anexos.php';

if (!esta_logado()) {
    http_response_code(401);
    exit('Faça login para ver o anexo.');
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(422);
    exit('Anexo inválido.');
}

try {
    $st = getDb()->prepare('SELECT an.nome_original, an.arquivo, an.mime, ac.publica, ac.chamado_id
                            FROM anexos an JOIN chamado_acoes ac ON ac.id = an.acao_id WHERE an.id = ?');
    $st->execute([$id]);
    $anexo = $st->fetch();
    $chamado = $anexo ? carregar_chamado((int) $anexo['chamado_id']) : null;

    if (!$anexo || !$chamado || !pode_ver_chamado($chamado) || (!$anexo['publica'] && !eh_equipe())) {
        http_response_code(404);
        exit('Anexo não encontrado.');
    }
    $caminho = caminho_anexo($anexo['arquivo']);
    if (!is_file($caminho)) {
        http_response_code(404);
        exit('Arquivo não encontrado no servidor.');
    }

    // Imagem e PDF abrem no navegador; o resto baixa
    $inline = preg_match('#^(image/(jpeg|png|gif|webp)|application/pdf)$#', $anexo['mime']);
    $nome = preg_replace('/[^\w.\- ]/u', '_', $anexo['nome_original']);
    header('Content-Type: ' . $anexo['mime']);
    header('Content-Length: ' . filesize($caminho));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $nome . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=3600');
    readfile($caminho);
} catch (Throwable $e) {
    error_log('[helpdesk] baixar-anexo: ' . $e->getMessage());
    http_response_code(500);
    exit('Falha ao abrir o anexo.');
}
