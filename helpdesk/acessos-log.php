<?php
/** Registro de uso dos acessos de uma empresa (GET, só admin: empresa_id). Últimos 300. */
$PERFIL_API = 'admin';
require_once __DIR__ . '/api.php';

try {
    $empresaId = get_int('empresa_id');
    if (!$empresaId) responder(['erro' => 'Empresa inválida.'], 422);
    $st = getDb()->prepare('SELECT l.acao, l.descricao, l.ip, l.criado_em, u.nome AS usuario
                            FROM acessos_log l JOIN usuarios u ON u.id = l.usuario_id
                            WHERE l.empresa_id = ? ORDER BY l.id DESC LIMIT 300');
    $st->execute([$empresaId]);
    responder(['sucesso' => true, 'log' => $st->fetchAll()]);
} catch (Throwable $e) {
    falha($e, 'Falha ao carregar o registro');
}
