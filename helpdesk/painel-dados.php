<?php
/**
 * Dados dos painéis (GET).
 * Cliente: contadores dos chamados que ele vê.
 * Equipe (painel novo, 12/12/2026): o foco é a IDADE dos chamados, para nenhum
 * ticket ser esquecido com um consultor (pedido do Felipe). Contadores gerais,
 * os pendentes mais antigos (meus e de todos), pendentes por serviço e a carga
 * de cada consultor. A urgência fica em segundo plano: a classificação dela
 * nem sempre é confiável.
 */
require_once __DIR__ . '/api.php';

$u = usuario();

/** Pendentes por status e abertos hoje, para um filtro SQL (painel do cliente). */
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

/** Pendentes mais antigos (por data de abertura), com dias aberto e dias parado. */
function mais_antigos(PDO $db, string $filtro, array $params, int $limite): array
{
    $st = $db->prepare("SELECT c.id, c.assunto, c.status, c.justificativa, c.criado_em, c.ultima_acao_em,
                               e.nome AS empresa, r.nome AS responsavel,
                               DATEDIFF(CURDATE(), DATE(c.criado_em)) AS dias_aberto,
                               DATEDIFF(CURDATE(), DATE(COALESCE(c.ultima_acao_em, c.criado_em))) AS dias_parado
                        FROM chamados c
                        JOIN empresas e ON e.id = c.empresa_id
                        LEFT JOIN usuarios r ON r.id = c.responsavel_id
                        WHERE c.status IN ('novo','em_atendimento','aguardando') AND $filtro
                        ORDER BY c.criado_em DESC, c.id DESC
                        LIMIT $limite");
    $st->execute($params);
    $linhas = $st->fetchAll();
    foreach ($linhas as &$l) $l['status_rotulo'] = rotulo_status($l['status'], $l['justificativa']);
    return $linhas;
}

try {
    $db = getDb();
    if (eh_equipe()) {
        $diasCritico = 15;   // destaque de chamado antigo (Felipe, 12/12/2026: 15+ dias)
        $r = [];

        $k = $db->prepare("SELECT
                COUNT(*) AS em_aberto,
                SUM(responsavel_id IS NULL) AS sem_responsavel,
                SUM(status = 'aguardando') AS aguardando,
                SUM(DATE(criado_em) = CURDATE()) AS abertos_hoje,
                -- Idade só conta com o chamado na mão da Newsiga: Novo ou Em atendimento (Felipe, 12/12/2026)
                SUM(status IN ('novo','em_atendimento') AND criado_em <= NOW() - INTERVAL ? DAY) AS mais_antigos,
                SUM(responsavel_id = ?) AS meus,
                MAX(CASE WHEN responsavel_id = ? AND status IN ('novo','em_atendimento') THEN DATEDIFF(CURDATE(), DATE(criado_em)) END) AS meu_mais_antigo
            FROM chamados WHERE status IN ('novo','em_atendimento','aguardando')");
        $k->execute([$diasCritico, $u['id'], $u['id']]);
        $r['kpi'] = array_map(fn($v) => $v === null ? null : (int) $v, $k->fetch());
        $r['kpi']['dias_critico'] = $diasCritico;

        // Aguardando há prazo − 1 dia ou mais: viram Resolvido no próximo dia
        $st = $db->prepare("SELECT COUNT(*) FROM chamados WHERE status = 'aguardando' AND aguardando_desde <= NOW() - INTERVAL ? DAY");
        $st->execute([max(0, (int) parametro('prazo_aguardando_dias', '5') - 1)]);
        $r['kpi']['resolvem_amanha'] = (int) $st->fetchColumn();

        $r['antigos_meus'] = mais_antigos($db, 'c.responsavel_id = ?', [$u['id']], 100);
        $r['antigos_todos'] = mais_antigos($db, '1 = 1', [], 100);

        $r['por_servico'] = $db->query("SELECT c.servico_id, COALESCE(s.nome, 'Sem serviço') AS nome, COUNT(*) AS n
                                        FROM chamados c LEFT JOIN servicos s ON s.id = c.servico_id
                                        WHERE c.status IN ('novo','em_atendimento','aguardando')
                                        GROUP BY c.servico_id, s.nome ORDER BY n DESC, nome")->fetchAll();

        // Carga por consultor ativo (inclusive quem está sem nada), de quem tem mais chamados para quem tem menos (Felipe, 12/12/2026)
        $st = $db->prepare("SELECT u.id, u.nome,
                                   COUNT(c.id) AS pendentes,
                                   COALESCE(SUM(c.status IN ('novo','em_atendimento') AND c.criado_em <= NOW() - INTERVAL ? DAY), 0) AS antigos,
                                   MAX(CASE WHEN c.status IN ('novo','em_atendimento') THEN DATEDIFF(CURDATE(), DATE(c.criado_em)) END) AS mais_antigo
                            FROM usuarios u
                            LEFT JOIN chamados c ON c.responsavel_id = u.id AND c.status IN ('novo','em_atendimento','aguardando')
                            WHERE u.tipo IN ('consultor','admin') AND u.status = 'ativo'
                            GROUP BY u.id, u.nome
                            -- MySQL da Hostgator não aceita apelido de agregação dentro de expressão no ORDER BY
                            ORDER BY COUNT(c.id) DESC, MIN(c.criado_em), u.nome");
        $st->execute([$diasCritico]);
        $r['carga'] = $st->fetchAll();

        $r['avisos'] = $db->query('SELECT a.id, a.titulo, a.texto, a.criado_em, u.nome AS autor FROM avisos a JOIN usuarios u ON u.id = a.autor_id
                                   WHERE a.ativo = 1 ORDER BY a.criado_em DESC LIMIT 5')->fetchAll();
        $r['emails_revisao'] = (int) $db->query("SELECT COUNT(*) FROM emails_recebidos WHERE status = 'em_revisao'")->fetchColumn();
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
