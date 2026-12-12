<?php
require_once __DIR__ . '/auth.php';
header('Location: ' . (esta_logado() ? pagina_inicial() : '/login.php'));
exit;
