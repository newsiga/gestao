<?php
/** Atualiza os valores dos parâmetros existentes (não cria chaves novas). */
require_once __DIR__ . '/api.php';
exigir_post();

try {
    $db = getDb();
    $chaves = array_column($db->query('SELECT chave FROM parametros')->fetchAll(), 'chave');
    $st = $db->prepare('UPDATE parametros SET valor = ? WHERE chave = ?');
    $alterados = 0;
    foreach ($chaves as $chave) {
        $valor = post_decimal($chave);
        if ($valor !== null && $valor >= 0) {
            $st->execute([$valor, $chave]);
            $alterados++;
        }
    }
    responder(['sucesso' => true, 'alterados' => $alterados]);
} catch (Throwable $e) {
    falha($e, 'Falha ao gravar parâmetros');
}
