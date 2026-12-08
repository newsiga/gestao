<?php
/**
 * Conexão PDO com o banco do sistema de Obras (banco próprio, separado
 * do CRM). As credenciais ficam em config-obras.php, um nível acima de
 * obras/ e fora do Git. Modelo: docs/obras-config.example.php.
 */

$configPath = __DIR__ . '/../config-obras.php';

if (!file_exists($configPath)) {
    throw new RuntimeException('Arquivo de configuração não encontrado: ' . $configPath);
}

require_once $configPath; // DB_HOST, DB_NAME, DB_USER, DB_PASS, OBRAS_USUARIOS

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
    }

    return $pdo;
}
