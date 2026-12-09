<?php
/** Tira uma loja da cotação, com os preços e as fotos do orçamento dela. */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/anexos.php';
require_once __DIR__ . '/cotacao-comum.php';
exigir_post();

try {
    $db = getDb();
    $id = post_int('id');
    exigir_aberta(cotacao_de($db, 'cotacao_lojas', $id));

    $st = $db->prepare('SELECT arquivo FROM cotacao_anexos WHERE loja_id = ?');
    $st->execute([$id]);
    $arquivos = $st->fetchAll(PDO::FETCH_COLUMN);

    $db->prepare('DELETE FROM cotacao_lojas WHERE id = ?')->execute([$id]);
    foreach ($arquivos as $arquivo) {
        $caminho = caminho_anexo($arquivo);
        if (is_file($caminho)) unlink($caminho);
    }
    responder(['sucesso' => true]);
} catch (Throwable $e) {
    falha($e, 'Falha ao tirar a loja');
}
