<?php
/**
 * Acessos dos clientes (GET, equipe).
 * Sem empresa_id: empresas ativas com a quantidade de acessos.
 * Com empresa_id: os acessos da empresa, SEM a senha (só tem_senha); a senha
 * sai apenas por acessos-senha.php, que registra quem viu.
 */
$PERFIL_API = 'equipe';
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/acessos-comum.php';

try {
    $db = getDb();
    $r = ['sucesso' => true, 'cripto_ok' => cripto_configurada(), 'tipos' => ACESSO_TIPOS];
    $empresaId = get_int('empresa_id');
    if (!$empresaId) {
        $r['empresas'] = $db->query("SELECT e.id, e.nome, COUNT(a.id) AS n
                                     FROM empresas e LEFT JOIN acessos a ON a.empresa_id = e.id
                                     WHERE e.status = 'ativa'
                                     GROUP BY e.id, e.nome ORDER BY e.nome")->fetchAll();
        responder($r);
    }
    $st = $db->prepare('SELECT id, nome FROM empresas WHERE id = ?');
    $st->execute([$empresaId]);
    $r['empresa'] = $st->fetch() ?: responder(['erro' => 'Empresa não encontrada.'], 404);

    $st = $db->prepare('SELECT a.id, a.titulo, a.tipo, a.endereco, a.usuario, a.senha_cripto, a.observacoes_cripto,
                               a.criado_em, a.atualizado_em, cu.nome AS criado_por, au.nome AS atualizado_por
                        FROM acessos a
                        JOIN usuarios cu ON cu.id = a.criado_por
                        LEFT JOIN usuarios au ON au.id = a.atualizado_por
                        WHERE a.empresa_id = ? ORDER BY FIELD(a.tipo, \'servidor\', \'banco\', \'protheus\', \'vpn\', \'acesso_remoto\', \'outro\'), a.titulo');
    $st->execute([$empresaId]);
    $r['acessos'] = array_map(function ($a) use ($r) {
        $a['tem_senha'] = $a['senha_cripto'] !== null;
        try { $a['observacoes'] = $r['cripto_ok'] ? decifrar($a['observacoes_cripto']) : null; }
        catch (Throwable $e) { $a['observacoes'] = null; $a['erro_cripto'] = true; }
        unset($a['senha_cripto'], $a['observacoes_cripto']);
        return $a;
    }, $st->fetchAll());
    responder($r);
} catch (Throwable $e) {
    falha($e, 'Falha ao carregar os acessos');
}
