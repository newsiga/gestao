<?php
require_once __DIR__ . '/api.php';

try {
    $parametros = getDb()->query('SELECT chave, valor, descricao FROM parametros ORDER BY chave')->fetchAll();
    responder(['sucesso' => true, 'parametros' => $parametros]);
} catch (Throwable $e) {
    falha($e, 'Falha ao listar parâmetros');
}
