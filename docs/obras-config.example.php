<?php
/**
 * Modelo do config-obras.php. O arquivo real fica SÓ no servidor, em
 * ~/repos/gestao/config-obras.php (um nível acima de obras/), e está no
 * .gitignore. Valores abaixo são fictícios.
 *
 * Hash de senha: php -r "echo password_hash('SENHA', PASSWORD_DEFAULT), PHP_EOL;"
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'hgnew010_obras');
define('DB_USER', 'hgnew010_obras');
define('DB_PASS', 'troque-esta-senha');

// Login: usuário => nome exibido e hash da senha.
define('OBRAS_USUARIOS', [
    'felipe'   => ['nome' => 'Felipe',   'hash' => '$2y$10$...'],
    'paulinho' => ['nome' => 'Paulinho', 'hash' => '$2y$10$...'],
]);
