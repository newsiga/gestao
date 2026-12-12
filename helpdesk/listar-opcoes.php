<?php
/** Listas para os selects das telas. Cliente recebe só serviços e categorias. */
require_once __DIR__ . '/api.php';

try {
    $db = getDb();
    $r = [
        'sucesso'    => true,
        'servicos'   => $db->query('SELECT id, nome, equipe_id FROM servicos WHERE ativo = 1 ORDER BY nome')->fetchAll(),
        'categorias' => $db->query('SELECT id, nome FROM categorias WHERE ativa = 1 ORDER BY nome')->fetchAll(),
    ];
    if (eh_equipe()) {
        $r['equipes'] = $db->query('SELECT id, nome FROM equipes WHERE ativa = 1 ORDER BY nome')->fetchAll();
        $r['consultores'] = $db->query("SELECT u.id, u.nome, GROUP_CONCAT(ue.equipe_id) AS equipes
                                         FROM usuarios u LEFT JOIN usuario_equipes ue ON ue.usuario_id = u.id
                                         WHERE u.tipo IN ('consultor','admin') AND u.status = 'ativo'
                                         GROUP BY u.id, u.nome ORDER BY u.nome")->fetchAll();
        $r['empresas'] = $db->query("SELECT id, nome FROM empresas WHERE status = 'ativa' ORDER BY nome")->fetchAll();
        $r['tipos_hora'] = $db->query('SELECT id, nome FROM tipos_hora WHERE ativo = 1 ORDER BY nome')->fetchAll();
    }
    responder($r);
} catch (Throwable $e) {
    falha($e, 'Falha ao carregar as opções');
}
