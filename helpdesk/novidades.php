<?php
/**
 * Respostas de cliente ainda não vistas (GET, equipe). As telas da equipe consultam
 * a cada minuto (helpdesk.js, vigiarRespostas) para destacar o menu e tocar o aviso sonoro.
 * Conta para o usuário: tickets dele e tickets sem responsável. Migração 005.
 */
$PERFIL_API = 'equipe';
require_once __DIR__ . '/api.php';

try {
    $st = getDb()->prepare("SELECT c.id, c.assunto, c.cliente_respondeu_em AS em, e.nome AS empresa
                            FROM chamados c JOIN empresas e ON e.id = c.empresa_id
                            WHERE c.cliente_respondeu_em IS NOT NULL
                              AND (c.responsavel_id = ? OR c.responsavel_id IS NULL)
                            ORDER BY c.cliente_respondeu_em DESC LIMIT 50");
    $st->execute([usuario()['id']]);
    responder(['sucesso' => true, 'respostas' => $st->fetchAll()]);
} catch (Throwable $e) {
    falha($e, 'Falha ao consultar as respostas');
}
