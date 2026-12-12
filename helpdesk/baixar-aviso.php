<?php
/** Arquivo de um aviso do mural (GET id). Equipe vê todos; cliente só os ativos, gerais ou da empresa dele. */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/comum.php';
require_once __DIR__ . '/anexos.php';

if (!esta_logado()) { http_response_code(401); exit('Faça login para abrir o arquivo.'); }
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
try {
    $st = getDb()->prepare('SELECT arquivo, arquivo_nome, arquivo_mime, empresa_id, ativo FROM avisos WHERE id = ?');
    $st->execute([$id ?: 0]);
    $a = $st->fetch();
    $u = usuario();
    $pode = $a && $a['arquivo'] && (eh_equipe() || ($a['ativo'] && ($a['empresa_id'] === null || (int) $a['empresa_id'] === (int) $u['empresa_id'])));
    if (!$pode) { http_response_code(404); exit('Arquivo não encontrado.'); }
    $caminho = caminho_anexo($a['arquivo']);
    if (!is_file($caminho)) { http_response_code(404); exit('Arquivo não encontrado no servidor.'); }
    $inline = preg_match('#^(image/(jpeg|png|gif|webp)|application/pdf)$#', $a['arquivo_mime']);
    $nome = preg_replace('/[^\w.\- ]/u', '_', $a['arquivo_nome']);
    header('Content-Type: ' . $a['arquivo_mime']);
    header('Content-Length: ' . filesize($caminho));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $nome . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=3600');
    readfile($caminho);
} catch (Throwable $e) {
    error_log('[helpdesk] baixar-aviso: ' . $e->getMessage());
    http_response_code(500);
    exit('Falha ao abrir o arquivo.');
}
