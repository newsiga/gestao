<?php
/** Contadores dos painéis (GET). Cliente: os chamados que ele vê. Equipe: meus, minha equipe e todos. */
require_once __DIR__ . '/api.php';

$u = usuario();

/** Pendentes por status e abertos hoje, para um filtro SQL. */
function contar(PDO $db, string $filtro, array $params): array
{
    $st = $db->prepare("SELECT
            SUM(c.status IN ('novo','em_atendimento','aguardando')) AS pendentes,
            SUM(c.status = 'novo') AS novos,
            SUM(c.status = 'em_atendimento') AS em_atendimento,
            SUM(c.status = 'aguardando') AS aguardando,
            SUM(DATE(c.criado_em) = CURDATE()) AS abertos_hoje
        FROM chamados c WHERE $filtro");
    $st->execute($params);
    return array_map('intval', $st->fetch());
}

try {
    $db = getDb();
    if (eh_equipe()) {
        $r = [
            'meus'   => contar($db, 'c.responsavel_id = ?', [$u['id']]),
            'equipe' => contar($db, 'c.equipe_id IN (SELECT equipe_id FROM usuario_equipes WHERE usuario_id = ?)', [$u['id']]),
            'todos'  => contar($db, '1 = 1', []),
        ];
        $st = $db->prepare('SELECT GROUP_CONCAT(e.nome ORDER BY e.nome SEPARATOR ", ") FROM equipes e JOIN usuario_equipes ue ON ue.equipe_id = e.id WHERE ue.usuario_id = ?');
        $st->execute([$u['id']]);
        $r['minhas_equipes'] = $st->fetchColumn() ?: '';
        $r['avisos'] = $db->query('SELECT a.id, a.titulo, a.texto, a.criado_em, u.nome AS autor FROM avisos a JOIN usuarios u ON u.id = a.autor_id
                                   WHERE a.ativo = 1 ORDER BY a.criado_em DESC LIMIT 5')->fetchAll();
        $r['emails_revisao'] = (int) $db->query("SELECT COUNT(*) FROM emails_recebidos WHERE status = 'em_revisao'")->fetchColumn();
        // Aguardando há prazo − 1 dia ou mais: viram Resolvido no próximo dia
        $st = $db->prepare("SELECT COUNT(*) FROM chamados WHERE status = 'aguardando' AND aguardando_desde <= NOW() - INTERVAL ? DAY");
        $st->execute([max(0, (int) parametro('prazo_aguardando_dias', '5') - 1)]);
        $r['resolvem_amanha'] = (int) $st->fetchColumn();
    } else {
        $filtro = 'c.empresa_id = ?';
        $params = [$u['empresa_id']];
        if (!$u['ve_chamados_empresa']) {
            $filtro .= ' AND (c.solicitante_id = ? OR EXISTS (SELECT 1 FROM chamado_copias cc WHERE cc.chamado_id = c.id AND (cc.usuario_id = ? OR cc.email = ?)))';
            array_push($params, $u['id'], $u['id'], $u['email']);
        }
        $r = contar($db, $filtro, $params);
        $st = $db->prepare("SELECT COUNT(*) FROM chamados c WHERE $filtro AND c.status = 'resolvido'
                            AND NOT EXISTS (SELECT 1 FROM aprovacoes_resolucao ap WHERE ap.chamado_id = c.id AND ap.resposta IS NOT NULL AND ap.respondido_em >= c.resolvido_em)");
        $st->execute($params);
        $r['aguardando_aprovacao'] = (int) $st->fetchColumn();
    }
    responder(['sucesso' => true] + $r);
} catch (Throwable $e) {
    falha($e, 'Falha ao carregar o painel');
}
