<?php
/**
 * Anexos das ações. Os arquivos ficam FORA do repositório e da pasta
 * pública, em ANEXOS_DIR (config-helpdesk.php) ou ~/helpdesk-anexos, numa
 * subpasta por mês. Só são servidos por baixar-anexo.php, que confere se o
 * usuário pode ver o chamado.
 */

const ANEXO_TIPOS = [
    'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp',
    'image/heic' => 'heic', 'image/heif' => 'heif', 'image/bmp' => 'bmp',
    'application/pdf' => 'pdf',
    'text/plain' => 'txt', 'text/csv' => 'csv', 'text/xml' => 'xml', 'application/xml' => 'xml',
    'application/zip' => 'zip', 'application/x-zip-compressed' => 'zip', 'application/x-rar' => 'rar',
    'application/x-7z-compressed' => '7z',
    'application/msword' => 'doc', 'application/vnd.ms-excel' => 'xls', 'application/vnd.ms-powerpoint' => 'ppt',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
    'message/rfc822' => 'eml',
];
const ANEXO_MAX_POR_ACAO = 10;

function pasta_anexos(): string
{
    $dir = defined('ANEXOS_DIR') ? ANEXOS_DIR : dirname(__DIR__, 3) . '/helpdesk-anexos';
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('Não foi possível criar a pasta de anexos.');
    }
    return rtrim($dir, '/');
}

/** Caminho no disco; só aceita o nome gerado pelo sistema (AAAA-MM/hash.ext). */
function caminho_anexo(string $arquivo): string
{
    if (!preg_match('#^\d{4}-\d{2}/[a-f0-9]{32}\.[a-z0-9]{2,4}$#', $arquivo)) {
        throw new RuntimeException('Nome de arquivo inválido.');
    }
    return pasta_anexos() . '/' . $arquivo;
}

/**
 * Lê e valida os arquivos enviados no campo "arquivos[]". Devolve a lista
 * pronta para gravar, ou lança InvalidArgumentException com a mensagem ao usuário.
 */
function validar_uploads(): array
{
    $f = $_FILES['arquivos'] ?? null;
    if (!$f || !is_array($f['name'])) return [];

    $maxBytes = (int) parametro('anexo_max_mb', '20') * 1024 * 1024;
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $lista = [];

    foreach ($f['name'] as $i => $nome) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        if ($f['error'][$i] !== UPLOAD_ERR_OK) {
            $grande = in_array($f['error'][$i], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
            throw new InvalidArgumentException($grande ? "\"$nome\" passa de " . parametro('anexo_max_mb', '20') . ' MB, o limite de cada anexo.' : "Falha no envio de \"$nome\".");
        }
        if ($f['size'][$i] > $maxBytes) {
            throw new InvalidArgumentException("\"$nome\" passa de " . parametro('anexo_max_mb', '20') . ' MB, o limite de cada anexo.');
        }
        $mime = $finfo->file($f['tmp_name'][$i]) ?: 'application/octet-stream';
        if (!isset(ANEXO_TIPOS[$mime])) {
            throw new InvalidArgumentException("Tipo de arquivo não aceito: \"$nome\".");
        }
        $lista[] = [
            'tmp'  => $f['tmp_name'][$i],
            'nome' => mb_substr(basename((string) $nome), 0, 200) ?: 'arquivo',
            'mime' => $mime,
            'ext'  => ANEXO_TIPOS[$mime],
            'tam'  => (int) $f['size'][$i],
        ];
    }
    if (count($lista) > ANEXO_MAX_POR_ACAO) {
        throw new InvalidArgumentException('Envie no máximo ' . ANEXO_MAX_POR_ACAO . ' arquivos por vez.');
    }
    return $lista;
}

/** Move um arquivo validado para a pasta do mês. Devolve o nome gravado (AAAA-MM/hash.ext). */
function mover_upload(array $a): string
{
    $mes = date('Y-m');
    $dir = pasta_anexos() . '/' . $mes;
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('Não foi possível criar a pasta do mês.');
    }
    $arquivo = $mes . '/' . bin2hex(random_bytes(16)) . '.' . $a['ext'];
    if (!move_uploaded_file($a['tmp'], pasta_anexos() . '/' . $arquivo)) {
        throw new RuntimeException('Não foi possível gravar "' . $a['nome'] . '" no servidor.');
    }
    return $arquivo;
}

/** Move os arquivos validados para a pasta e grava em anexos. */
function gravar_anexos(PDO $db, int $acaoId, array $lista): void
{
    if (!$lista) return;
    $mes = date('Y-m');
    $dir = pasta_anexos() . '/' . $mes;
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('Não foi possível criar a pasta do mês.');
    }
    $ins = $db->prepare('INSERT INTO anexos (acao_id, nome_original, arquivo, mime, tamanho) VALUES (?,?,?,?,?)');
    foreach ($lista as $a) {
        $arquivo = $mes . '/' . bin2hex(random_bytes(16)) . '.' . $a['ext'];
        if (!move_uploaded_file($a['tmp'], pasta_anexos() . '/' . $arquivo)) {
            throw new RuntimeException('Não foi possível gravar "' . $a['nome'] . '" no servidor.');
        }
        $ins->execute([$acaoId, $a['nome'], $arquivo, $a['mime'], $a['tam']]);
    }
}

/**
 * Grava um anexo que chegou como conteúdo (e-mail recebido pelo Postmark), não por upload.
 * Lança InvalidArgumentException se o tipo não for aceito ou passar do limite.
 */
function gravar_anexo_conteudo(PDO $db, int $acaoId, string $nome, string $conteudo, int $inline = 0): void
{
    $maxBytes = (int) parametro('anexo_max_mb', '20') * 1024 * 1024;
    if (strlen($conteudo) > $maxBytes) throw new InvalidArgumentException("\"$nome\" passa de " . parametro('anexo_max_mb', '20') . ' MB.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($conteudo) ?: 'application/octet-stream';
    if (!isset(ANEXO_TIPOS[$mime])) throw new InvalidArgumentException("Tipo de arquivo não aceito: \"$nome\".");

    $mes = date('Y-m');
    $dir = pasta_anexos() . '/' . $mes;
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('Não foi possível criar a pasta do mês.');
    }
    $arquivo = $mes . '/' . bin2hex(random_bytes(16)) . '.' . ANEXO_TIPOS[$mime];
    if (file_put_contents(pasta_anexos() . '/' . $arquivo, $conteudo) === false) {
        throw new RuntimeException('Não foi possível gravar "' . $nome . '" no servidor.');
    }
    $db->prepare('INSERT INTO anexos (acao_id, nome_original, arquivo, mime, tamanho, inline) VALUES (?,?,?,?,?,?)')
       ->execute([$acaoId, mb_substr(basename($nome), 0, 200) ?: 'arquivo', $arquivo, $mime, strlen($conteudo), $inline]);
}
