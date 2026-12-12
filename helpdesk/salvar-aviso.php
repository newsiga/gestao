<?php
/**
 * Mural de avisos aos clientes (POST, admin). acao = salvar | excluir.
 * Salvar: id (vazio = novo), titulo, texto, empresa_id (vazio = todos os clientes),
 * link (http/https), ativo, arquivos[] (um arquivo, ex.: manual do portal), remover_arquivo.
 */
$PERFIL_API = 'admin';
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/anexos.php';
exigir_post();

$id = post_int('id');
$db = getDb();

function aviso_atual(PDO $db, ?int $id): ?array
{
    if (!$id) return null;
    $st = $db->prepare('SELECT * FROM avisos WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Apaga o arquivo do disco, sem interromper se ele já não existir. */
function apagar_arquivo_aviso(?string $arquivo): void
{
    if (!$arquivo) return;
    try { $c = caminho_anexo($arquivo); if (is_file($c)) unlink($c); } catch (Throwable $e) { error_log('[helpdesk] aviso: ' . $e->getMessage()); }
}

try {
    if (($_POST['acao'] ?? '') === 'excluir') {
        $a = aviso_atual($db, $id);
        if (!$a) responder(['erro' => 'Aviso não encontrado.'], 404);
        $db->prepare('DELETE FROM avisos WHERE id = ?')->execute([$id]);
        apagar_arquivo_aviso($a['arquivo']);
        responder(['sucesso' => true]);
    }

    $titulo = post_texto('titulo', 150);
    if (!$titulo) responder(['erro' => 'Informe o título do aviso.'], 422);
    $texto = post_texto('texto', 5000);
    $empresaId = post_int('empresa_id');
    $link = post_texto('link', 500);
    if ($link && !preg_match('#^https?://#i', $link)) responder(['erro' => 'O link precisa começar com http:// ou https://.'], 422);
    $ativo = post_bool('ativo');

    $uploads = validar_uploads();
    if (count($uploads) > 1) responder(['erro' => 'Envie só um arquivo por aviso.'], 422);
    $antes = aviso_atual($db, $id);
    if ($id && !$antes) responder(['erro' => 'Aviso não encontrado.'], 404);

    $arquivo = $antes['arquivo'] ?? null; $nome = $antes['arquivo_nome'] ?? null; $mime = $antes['arquivo_mime'] ?? null;
    $velho = null;
    if ($uploads) { $velho = $arquivo; $arquivo = mover_upload($uploads[0]); $nome = $uploads[0]['nome']; $mime = $uploads[0]['mime']; }
    elseif (post_bool('remover_arquivo')) { $velho = $arquivo; $arquivo = $nome = $mime = null; }

    if ($id) {
        $db->prepare('UPDATE avisos SET titulo = ?, texto = ?, empresa_id = ?, link = ?, arquivo = ?, arquivo_nome = ?, arquivo_mime = ?, ativo = ? WHERE id = ?')
           ->execute([$titulo, $texto, $empresaId, $link, $arquivo, $nome, $mime, $ativo, $id]);
    } else {
        $db->prepare('INSERT INTO avisos (titulo, texto, empresa_id, link, arquivo, arquivo_nome, arquivo_mime, ativo, autor_id) VALUES (?,?,?,?,?,?,?,?,?)')
           ->execute([$titulo, $texto, $empresaId, $link, $arquivo, $nome, $mime, $ativo, usuario()['id']]);
        $id = (int) $db->lastInsertId();
    }
    apagar_arquivo_aviso($velho);
    responder(['sucesso' => true, 'id' => $id]);
} catch (InvalidArgumentException $e) {
    responder(['erro' => $e->getMessage()], 422);
} catch (Throwable $e) {
    falha($e, 'Falha ao salvar o aviso');
}
