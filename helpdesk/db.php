<?php
/**
 * Conexão PDO com o banco do Helpdesk (banco próprio, separado do CRM).
 * As credenciais ficam em config-helpdesk.php, um nível acima de
 * helpdesk/ e fora do Git. Modelo: docs/helpdesk-config.example.php.
 */

$configPath = __DIR__ . '/../config-helpdesk.php';

if (!file_exists($configPath)) {
    http_response_code(503);
    exit('Helpdesk ainda não configurado: falta o config-helpdesk.php no servidor.');
}

require_once $configPath;

date_default_timezone_set('America/Recife');

function getDb(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';

        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        // Mesmo fuso do PHP, para CURRENT_TIMESTAMP e NOW() baterem com as telas
        $pdo->exec("SET time_zone = '-03:00'");
    }

    return $pdo;
}

/** Parâmetro da tabela parametros, com valor padrão se não existir. */
function parametro(string $chave, string $padrao = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = getDb()->query('SELECT chave, valor FROM parametros')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return $cache[$chave] ?? $padrao;
}
