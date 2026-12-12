<?php
/** Todos os cadastros simples, ativos e inativos (GET, admin). */
$PERFIL_API = 'admin';
require_once __DIR__ . '/api.php';

try {
    $db = getDb();
    responder([
        'sucesso'       => true,
        'equipes'       => $db->query('SELECT id, nome, ativa AS ativo FROM equipes ORDER BY nome')->fetchAll(),
        'servicos'      => $db->query('SELECT s.id, s.nome, s.ativo, s.equipe_id, e.nome AS equipe FROM servicos s LEFT JOIN equipes e ON e.id = s.equipe_id ORDER BY s.nome')->fetchAll(),
        'categorias'    => $db->query('SELECT id, nome, ativa AS ativo FROM categorias ORDER BY nome')->fetchAll(),
        'tipos_hora'    => $db->query('SELECT id, nome, ativo FROM tipos_hora ORDER BY nome')->fetchAll(),
        'empresas'      => $db->query("SELECT id, nome, crm_cliente_id, (status = 'ativa') AS ativo FROM empresas ORDER BY nome")->fetchAll(),
        'departamentos' => $db->query('SELECT d.id, d.nome, d.empresa_id, e.nome AS empresa FROM departamentos d JOIN empresas e ON e.id = d.empresa_id ORDER BY e.nome, d.nome')->fetchAll(),
        'parametros'    => $db->query('SELECT chave, valor, descricao FROM parametros ORDER BY chave')->fetchAll(),
    ]);
} catch (Throwable $e) {
    falha($e, 'Falha ao carregar os cadastros');
}
