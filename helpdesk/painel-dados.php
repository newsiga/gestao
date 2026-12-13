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
            SUM(c.status = 'aguardando' AND (c.justificativa IS NULL OR c.justificativa = 'retorno_cliente')) AS aguardando,
            SUM(DATE(c.criado_em) = CURDATE()) AS abertos_hoje
        FROM chamados c WHERE $filtro");
    $st->execute($params);
    return array_map('intval', $st->fetch());
}

/** Pendentes mais antigos (por data de abertura), com dias aberto e dias parado. */
function mais_antigos(PDO $db, string $filtro, array $params, int $limite): array
{
    $st = $db->prepare("SELECT c.id, c.assunto, c.status, c.justificativa, c.criado_em, c.ultima_acao_em, c.cliente_respondeu_em,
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
                SUM(" . SQL_AGUARDA_CLIENTE . ") AS aguardando,
                SUM(status = 'aguardando' AND justificativa = 'chamado_totvs') AS aguardando_totvs,
                SUM(DATE(criado_em) = CURDATE()) AS abertos_hoje,
                -- Idade só conta com o chamado na mão da Newsiga: Novo ou Em atendimento (Felipe, 12/12/2026)
                SUM(status IN ('novo','em_atendimento') AND criado_em <= NOW() - INTERVAL ? DAY) AS mais_antigos,
                SUM(responsavel_id = ?) AS meus,
                MAX(CASE WHEN responsavel_id = ? AND status IN ('novo','em_atendimento') THEN DATEDIFF(CURDATE(), DATE(criado_em)) END) AS meu_mais_antigo
            FROM chamados WHERE status IN ('novo','em_atendimento','aguardando')");
        $k->execute([$diasCritico, $u['id'], $u['id']]);
        // Sem nenhum chamado pendente, as somas vêm NULL do banco: viram 0 (menos o "mais antigo", que fica sem valor)
        $r['kpi'] = [];
        foreach ($k->fetch() as $campo => $v) $r['kpi'][$campo] = $v === null ? ($campo === 'meu_mais_antigo' ? null : 0) : (int) $v;
        $r['kpi']['dias_critico'] = $diasCritico;

        // Aguardando há prazo − 1 dia ou mais: viram Resolvido no próximo dia
        $st = $db->prepare("SELECT COUNT(*) FROM chamados WHERE " . SQL_AGUARDA_CLIENTE . " AND aguardando_desde <= NOW() - INTERVAL ? DAY");
        $st->execute([max(0, (int) parametro('prazo_aguardando_dias', '5') - 1)]);
        $r['kpi']['resolvem_amanha'] = (int) $st->fetchColumn();

        $r['antigos_meus'] = mais_antigos($db, 'c.responsavel_id = ?', [$u['id']], 100);
        $r['antigos_todos'] = mais_antigos($db, '1 = 1', [], 100);

        $r['por_servico'] = $db->query("SELECT c.servico_id, COALESCE(s.nome, 'Sem serviço') AS nome, COUNT(*) AS n
                                        FROM chamados c LEFT JOIN servicos s ON s.id = c.servico_id
                                        WHERE c.status IN ('novo','em_atendimento','aguardando')
                                        GROUP BY c.servico_id, s.nome ORDER BY n DESC, nome")->fetchAll();

        // Ranking da equipe: consultores ativos (inclusive sem chamados), por resolvidos no mês (Felipe, 12/12/2026)
        $st = $db->prepare("SELECT u.id, u.nome,
                                   COUNT(c.id) AS pendentes,
                                   COALESCE(SUM(c.status = 'novo'), 0) AS novos,
                                   COALESCE(SUM(c.status = 'em_atendimento'), 0) AS em_atendimento,
                                   (SELECT COUNT(*) FROM chamados x WHERE x.responsavel_id = u.id
                                      AND x.resolvido_em >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) AS resolvidos_mes,
                                   COALESCE(SUM(c.status IN ('novo','em_atendimento') AND c.criado_em <= NOW() - INTERVAL ? DAY), 0) AS antigos,
                                   MAX(CASE WHEN c.status IN ('novo','em_atendimento') THEN DATEDIFF(CURDATE(), DATE(c.criado_em)) END) AS mais_antigo
                            FROM usuarios u
                            LEFT JOIN chamados c ON c.responsavel_id = u.id AND c.status IN ('novo','em_atendimento','aguardando')
                            WHERE u.tipo IN ('consultor','admin') AND u.status = 'ativo'
                            GROUP BY u.id, u.nome
                            -- MySQL da Hostgator não aceita apelido de agregação dentro de expressão no ORDER BY
                            ORDER BY resolvidos_mes DESC, COUNT(c.id), u.nome");
        $st->execute([$diasCritico]);
        $r['carga'] = $st->fetchAll();

        // Mural da equipe = acessos dos clientes, por empresa (Felipe, 12/12/2026)
        $r['acessos'] = $db->query("SELECT e.id, e.nome, COUNT(a.id) AS n FROM empresas e LEFT JOIN acessos a ON a.empresa_id = e.id
                                    WHERE e.status = 'ativa' GROUP BY e.id, e.nome ORDER BY e.nome")->fetchAll();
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
        // Mural de avisos aos clientes: os gerais e os da empresa do usuário
        $st = $db->prepare('SELECT id, titulo, texto, link, arquivo IS NOT NULL AS tem_arquivo, arquivo_nome, criado_em
                            FROM avisos WHERE ativo = 1 AND (empresa_id IS NULL OR empresa_id = ?) ORDER BY criado_em DESC LIMIT 10');
        $st->execute([$u['empresa_id']]);
        $r['avisos'] = $st->fetchAll();
    }
    responder(['sucesso' => true] + $r);
} catch (Throwable $e) {
    falha($e, 'Falha ao carregar o painel');
}
