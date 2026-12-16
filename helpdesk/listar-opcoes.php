<?php
/** Listas para os selects das telas. Cliente recebe só serviços e categorias. */
require_once __DIR__ . '/api.php';

try {
    $db = getDb();
    $r = [
        'sucesso'    => true,
        'servicos'   => $db->query('SELECT id, nome FROM servicos WHERE ativo = 1 ORDER BY nome')->fetchAll(),
        'categorias' => $db->query('SELECT id, nome FROM categorias WHERE ativa = 1 ORDER BY nome')->fetchAll(),
    ];
    if (eh_equipe()) {
        $r['consultores'] = $db->query("SELECT id, nome FROM usuarios
                                         WHERE tipo IN ('consultor','admin') AND status = 'ativo' ORDER BY nome")->fetchAll();
        $r['empresas'] = $db->query("SELECT id, nome FROM empresas WHERE status = 'ativa' ORDER BY nome")->fetchAll();
        $r['tipos_hora'] = $db->query('SELECT id, nome, dias, hora_inicio, hora_fim, padrao FROM tipos_hora WHERE ativo = 1 ORDER BY id')->fetchAll();
    }
    responder($r);
} catch (Throwable $e) {
    falha($e, 'Falha ao carregar as opções');
}
