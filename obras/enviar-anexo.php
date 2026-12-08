<?php
/** Recebe um comprovante (foto ou PDF) e liga ao lançamento. POST multipart: lancamento_id, arquivo. */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/anexos.php';
exigir_post();

$lancamentoId = post_int('lancamento_id');
$arq = $_FILES['arquivo'] ?? null;

// Arquivo maior que o post_max_size do PHP chega com POST e FILES vazios
if (!$lancamentoId || !$arq) {
    responder(['erro' => 'Arquivo não recebido. Ele pode ser maior que o limite do servidor.'], 422);
}
if ($arq['error'] !== UPLOAD_ERR_OK) {
    $msg = in_array($arq['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
        ? 'Arquivo maior que o limite do servidor.'
        : 'Falha no envio do arquivo (código ' . $arq['error'] . ').';
    responder(['erro' => $msg], 422);
}
if ($arq['size'] > ANEXO_TAMANHO_MAX) {
    responder(['erro' => 'Arquivo maior que 10 MB.'], 422);
}

$tipo = (new finfo(FILEINFO_MIME_TYPE))->file($arq['tmp_name']);
if (!isset(ANEXO_TIPOS[$tipo])) {
    responder(['erro' => 'Tipo de arquivo não aceito. Envie foto (JPG, PNG, WEBP, HEIC) ou PDF.'], 422);
}

try {
    $db = getDb();
    $st = $db->prepare('SELECT id FROM lancamentos WHERE id = ?');
    $st->execute([$lancamentoId]);
    if (!$st->fetch()) responder(['erro' => 'Lançamento não encontrado.'], 404);

    $arquivo = bin2hex(random_bytes(16)) . '.' . ANEXO_TIPOS[$tipo];
    if (!move_uploaded_file($arq['tmp_name'], caminho_anexo($arquivo))) {
        responder(['erro' => 'Não foi possível gravar o arquivo no servidor.'], 500);
    }

    $nomeOriginal = mb_substr(basename((string) $arq['name']), 0, 200) ?: 'comprovante';
    $db->prepare('INSERT INTO anexos (lancamento_id, nome_original, arquivo, tipo, tamanho, enviado_por) VALUES (?,?,?,?,?,?)')
       ->execute([$lancamentoId, $nomeOriginal, $arquivo, $tipo, (int) $arq['size'], usuario_atual()]);

    responder(['sucesso' => true, 'id' => (int) $db->lastInsertId()]);
} catch (Throwable $e) {
    falha($e, 'Falha ao gravar comprovante');
}
