<?php
/** Todos os cadastros simples, ativos e inativos (GET, admin). */
$PERFIL_API = 'admin';
require_once __DIR__ . '/api.php';

try {
    $db = getDb();
    responder([
        'sucesso'       => true,
        'equipes'       => $db->query('SELECT id, nome, ativa AS ativo FROM equipes ORDER BY nome')->fetchAll(),
        'servicos'      => $db->query('SELECT id, nome, ativo FROM servicos ORDER BY nome')->fetchAll(),
        'categorias'    => $db->query('SELECT id, nome, ativa AS ativo FROM categorias ORDER BY nome')->fetchAll(),
        'tipos_hora'    => $db->query('SELECT id, nome, ativo, dias, TIME_FORMAT(hora_inicio, \'%H:%i\') AS hora_inicio, TIME_FORMAT(hora_fim, \'%H:%i\') AS hora_fim, padrao FROM tipos_hora ORDER BY nome')->fetchAll(),
        'empresas'      => $db->query("SELECT *, (status = 'ativa') AS ativo FROM empresas ORDER BY nome")->fetchAll(), // * : emails_copia só existe depois da migração 012
        'departamentos' => $db->query('SELECT d.id, d.nome, d.empresa_id, e.nome AS empresa FROM departamentos d JOIN empresas e ON e.id = d.empresa_id ORDER BY e.nome, d.nome')->fetchAll(),
        'avisos'        => $db->query('SELECT a.id, a.titulo, a.texto, a.empresa_id, a.link, a.arquivo_nome, a.ativo, a.criado_em, e.nome AS empresa
                                               FROM avisos a LEFT JOIN empresas e ON e.id = a.empresa_id ORDER BY a.criado_em DESC')->fetchAll(),
        'parametros'    => $db->query('SELECT chave, valor, descricao FROM parametros ORDER BY chave')->fetchAll(),
    ]);
} catch (Throwable $e) {
    falha($e, 'Falha ao carregar os cadastros');
}
