<?php
/**
 * Comprovantes dos lançamentos. Os arquivos ficam FORA do repositório e
 * da pasta pública: por padrão em ~/obras-anexos (três níveis acima de
 * obras/), ou onde OBRAS_ANEXOS_DIR apontar no config-obras.php. Só são
 * servidos por baixar-anexo.php, que exige login.
 */

const ANEXO_TAMANHO_MAX = 10 * 1024 * 1024; // 10 MB
const ANEXO_TIPOS = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
    'image/heic' => 'heic',
    'image/heif' => 'heif',
    'application/pdf' => 'pdf',
];

function pasta_anexos(): string
{
    $dir = defined('OBRAS_ANEXOS_DIR') ? OBRAS_ANEXOS_DIR : dirname(__DIR__, 3) . '/obras-anexos';
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('Não foi possível criar a pasta de anexos.');
    }
    return rtrim($dir, '/');
}

/** Caminho do arquivo no disco; só aceita o nome gerado pelo sistema. */
function caminho_anexo(string $arquivo): string
{
    if (!preg_match('/^[a-f0-9]{32}\.[a-z]{3,4}$/', $arquivo)) {
        throw new RuntimeException('Nome de arquivo inválido.');
    }
    return pasta_anexos() . '/' . $arquivo;
}

/** Apaga do disco os arquivos de um lançamento (as linhas saem pelo ON DELETE CASCADE). */
function apagar_arquivos_do_lancamento(PDO $db, int $lancamentoId): void
{
    $st = $db->prepare('SELECT arquivo FROM anexos WHERE lancamento_id = ?');
    $st->execute([$lancamentoId]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $arquivo) {
        $caminho = caminho_anexo($arquivo);
        if (is_file($caminho)) unlink($caminho);
    }
}
