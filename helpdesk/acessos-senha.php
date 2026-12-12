<?php
/** Mostra ou copia a senha de um acesso (POST, equipe: id, acao = ver | copiar). Sempre registra quem pediu. */
$PERFIL_API = 'equipe';
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/acessos-comum.php';
exigir_post();

$id = post_int('id');
$acao = post_opcao('acao', ['ver', 'copiar']) ?? 'ver';
try {
    $db = getDb();
    $a = $id ? carregar_acesso($db, $id) : null;
    if (!$a) responder(['erro' => 'Acesso não encontrado.'], 404);
    if ($a['senha_cripto'] === null) responder(['erro' => 'Este acesso não tem senha gravada.'], 422);
    $senha = decifrar($a['senha_cripto']);
    registrar_acesso_log($db, (int) $a['id'], (int) $a['empresa_id'], $acao === 'copiar' ? 'copiar_senha' : 'ver_senha', $a['titulo']);
    responder(['sucesso' => true, 'senha' => $senha]);
} catch (Throwable $e) {
    falha($e, 'Falha ao abrir a senha');
}
