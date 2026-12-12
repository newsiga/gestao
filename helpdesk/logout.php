<?php
require_once __DIR__ . '/auth.php';
encerrar_sessao();
header('Location: /login.php');
exit;
