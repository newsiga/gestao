<?php
/** Usuários (GET, equipe). Filtros: tipo (cliente | equipe), empresa_id. Admin recebe também os inativos. */
$PERFIL_API = 'equipe';
require_once __DIR__ . '/api.php';

$where = [];
$params = [];
$tipo = $_GET['tipo'] ?? '';
if ($tipo === 'cliente') $where[] = "u.tipo = 'cliente'";
if ($tipo === 'equipe') $where[] = "u.tipo IN ('consultor','admin')";
if ($empresa = get_int('empresa_id')) { $where[] = 'u.empresa_id = ?'; $params[] = $empresa; }
if (!eh_admin()) $where[] = "u.status = 'ativo'";

try {
    $st = getDb()->prepare('SELECT u.id, u.tipo, u.nome, u.email, u.empresa_id, u.departamento_id, u.ve_chamados_empresa,
                                   u.status, u.assinatura, u.ultimo_login_em, (u.senha_hash IS NOT NULL) AS tem_senha,
                                   GREATEST(COALESCE(u.ultimo_chamado_em, \'1900-01-01\'),
                                            COALESCE((SELECT DATE(MAX(c.criado_em)) FROM chamados c WHERE c.solicitante_id = u.id AND c.origem <> \'movidesk\'), \'1900-01-01\')) AS ultimo_chamado,
                                   (SELECT MAX(t.criado_em) FROM senha_tokens t WHERE t.usuario_id = u.id AND t.tipo = \'acesso\') AS acesso_enviado_em,
                                   e.nome AS empresa, d.nome AS departamento, GROUP_CONCAT(ue.equipe_id) AS equipes
                            FROM usuarios u
                            LEFT JOIN empresas e ON e.id = u.empresa_id
                            LEFT JOIN departamentos d ON d.id = u.departamento_id
                            LEFT JOIN usuario_equipes ue ON ue.usuario_id = u.id
                            ' . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . '
                            GROUP BY u.id ORDER BY e.nome, u.nome');
    $st->execute($params);
    $usuarios = $st->fetchAll();
    // Assinatura limpa para exibir no editor do cadastro
    foreach ($usuarios as &$x) { $x['assinatura_html'] = assinatura_html($x['assinatura'] ?? ''); unset($x['assinatura']); }
    unset($x);
    responder(['sucesso' => true, 'usuarios' => $usuarios]);
} catch (Throwable $e) {
    falha($e, 'Falha ao listar os usuários');
}
