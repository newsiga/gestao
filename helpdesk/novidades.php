<?php
/**
 * Novidades para a equipe (GET). As telas da equipe consultam a cada minuto (helpdesk.js,
 * vigiarRespostas) para destacar o menu e tocar o aviso sonoro.
 *  - respostas: respostas de cliente ainda não vistas, nos tickets do usuário e nos sem
 *    responsável (migração 005).
 *  - novos: chamados Novos ainda sem responsável, para toda a equipe, que pode classificar
 *    (Felipe, 18/12/2026). Saem da lista quando alguém assume o chamado. Não entram os
 *    migrados do Movidesk nem os que o próprio usuário abriu em nome de um cliente.
 */
$PERFIL_API = 'equipe';
require_once __DIR__ . '/api.php';

try {
    $db = getDb();
    $st = $db->prepare("SELECT c.id, c.assunto, c.cliente_respondeu_em AS em, e.nome AS empresa
                        FROM chamados c JOIN empresas e ON e.id = c.empresa_id
                        WHERE c.cliente_respondeu_em IS NOT NULL
                          AND (c.responsavel_id = ? OR c.responsavel_id IS NULL)
                        ORDER BY c.cliente_respondeu_em DESC LIMIT 50");
    $st->execute([usuario()['id']]);
    $respostas = $st->fetchAll();

    $st = $db->prepare("SELECT c.id, c.assunto, c.criado_em AS em, e.nome AS empresa
                        FROM chamados c JOIN empresas e ON e.id = c.empresa_id
                        WHERE c.status = 'novo' AND c.responsavel_id IS NULL AND c.origem <> 'movidesk'
                          AND NOT EXISTS (SELECT 1 FROM chamado_acoes a
                                          WHERE a.chamado_id = c.id AND a.autor_id = ?
                                            AND a.id = (SELECT MIN(a2.id) FROM chamado_acoes a2 WHERE a2.chamado_id = c.id))
                        ORDER BY c.criado_em DESC LIMIT 50");
    $st->execute([usuario()['id']]);
    responder(['sucesso' => true, 'respostas' => $respostas, 'novos' => $st->fetchAll()]);
} catch (Throwable $e) {
    falha($e, 'Falha ao consultar as novidades');
}
