<?php
/**
 * Exclui uma cotação com itens, lojas, preços e fotos dos orçamentos.
 * Lançamentos já gerados por ela continuam (só perdem a ligação).
 */
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/anexos.php';
require_once __DIR__ . '/cotacao-comum.php';
exigir_post();

try {
    $db = getDb();
    $c = carregar_cotacao($db, post_int('id'));

    $st = $db->prepare('SELECT a.arquivo FROM cotacao_anexos a JOIN cotacao_lojas l ON l.id = a.loja_id WHERE l.cotacao_id = ?');
    $st->execute([$c['id']]);
    $arquivos = $st->fetchAll(PDO::FETCH_COLUMN);

    $db->prepare('DELETE FROM cotacoes WHERE id = ?')->execute([$c['id']]);
    foreach ($arquivos as $arquivo) {
        $caminho = caminho_anexo($arquivo);
        if (is_file($caminho)) unlink($caminho);
    }
    responder(['sucesso' => true]);
} catch (Throwable $e) {
    falha($e, 'Falha ao excluir a cotação');
}
