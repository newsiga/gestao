<?php
/** Recebe a foto ou PDF do orçamento de uma loja da cotação. POST multipart: loja_id, arquivo. */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/anexos.php';
require_once __DIR__ . '/cotacao-comum.php';
exigir_post();

$lojaId = post_int('loja_id');
$arq = $_FILES['arquivo'] ?? null;

// Arquivo maior que o post_max_size do PHP chega com POST e FILES vazios
if (!$lojaId || !$arq) {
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
    cotacao_de($db, 'cotacao_lojas', $lojaId); // 404 se a loja não existe

    $arquivo = bin2hex(random_bytes(16)) . '.' . ANEXO_TIPOS[$tipo];
    if (!move_uploaded_file($arq['tmp_name'], caminho_anexo($arquivo))) {
        responder(['erro' => 'Não foi possível gravar o arquivo no servidor.'], 500);
    }

    $nomeOriginal = mb_substr(basename((string) $arq['name']), 0, 200) ?: 'orcamento';
    $db->prepare('INSERT INTO cotacao_anexos (loja_id, nome_original, arquivo, tipo, tamanho, enviado_por) VALUES (?,?,?,?,?,?)')
       ->execute([$lojaId, $nomeOriginal, $arquivo, $tipo, (int) $arq['size'], usuario_atual()]);

    responder(['sucesso' => true, 'id' => (int) $db->lastInsertId()]);
} catch (Throwable $e) {
    falha($e, 'Falha ao gravar a foto do orçamento');
}
