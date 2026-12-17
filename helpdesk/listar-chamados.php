<?php
/**
 * Lista de chamados (GET).
 * Cliente: aba = pendentes | aprovacao | encerrados | todos (só os que ele pode ver).
 * Equipe:  escopo = todos | meus | sem_responsavel; status = pendentes | <status> | aguardando_cliente | aguardando_totvs | cliente_respondeu | todos;
 *          periodo = hoje (abertos hoje); idade = N (Novo ou Em atendimento abertos há N dias ou mais);
 *          resolvem = amanha (Aguardando cliente que o cron resolve no próximo dia);
 *          ordem = coluna clicada na lista (ticket | status | urgencia | responsavel | aberto | atualizado) e dir = asc | desc;
 *          antigos (abertura) e parados (última ação mais velha) continuam valendo nos links do painel;
 *          empresa_id, responsavel_id, servico_id, busca; pagina (50 por página).
 */
require_once __DIR__ . '/api.php';

$u = usuario();
$where = [];
$params = [];

// Aprovação pendente: resolvido e sem resposta de Concordo/Não concordo depois da resolução
$semAprovacao = 'NOT EXISTS (SELECT 1 FROM aprovacoes_resolucao ap WHERE ap.chamado_id = c.id
                 AND ap.resposta IS NOT NULL AND ap.respondido_em >= c.resolvido_em)';

if (!eh_equipe()) {
    $where[] = 'c.empresa_id = ?';
    $params[] = $u['empresa_id'];
    if (!$u['ve_chamados_empresa']) {
        $where[] = '(c.solicitante_id = ? OR EXISTS (SELECT 1 FROM chamado_copias cc WHERE cc.chamado_id = c.id AND (cc.usuario_id = ? OR cc.email = ?)))';
        array_push($params, $u['id'], $u['id'], $u['email']);
    }
    $aba = $_GET['aba'] ?? 'pendentes';
    if ($aba === 'pendentes')  $where[] = "c.status IN ('novo','em_atendimento','aguardando')";
    if ($aba === 'aprovacao')  $where[] = "c.status = 'resolvido' AND $semAprovacao";
    if ($aba === 'encerrados') $where[] = "c.status IN ('resolvido','fechado','cancelado')";
    // Card "Abertos hoje" do portal: todos os status, inclusive cancelado (Felipe, 12/12/2026)
    if (($_GET['periodo'] ?? '') === 'hoje') $where[] = 'DATE(c.criado_em) = CURDATE()';
} else {
    $escopo = $_GET['escopo'] ?? 'todos';
    if ($escopo === 'meus') { $where[] = 'c.responsavel_id = ?'; $params[] = $u['id']; }
    if ($escopo === 'sem_responsavel') $where[] = 'c.responsavel_id IS NULL';

    $status = $_GET['status'] ?? 'pendentes';
    if ($status === 'pendentes') $where[] = "c.status IN ('novo','em_atendimento','aguardando')";
    // Aguardando separado por motivo (12/12/2026): cliente ou chamado TOTVS
    elseif ($status === 'aguardando_cliente') $where[] = "c.status = 'aguardando' AND (c.justificativa IS NULL OR c.justificativa = 'retorno_cliente')";
    elseif ($status === 'aguardando_totvs') $where[] = "c.status = 'aguardando' AND c.justificativa = 'chamado_totvs'";
    // Resposta do cliente ainda não vista pelo responsável (migração 005)
    elseif ($status === 'cliente_respondeu') $where[] = 'c.cliente_respondeu_em IS NOT NULL';
    elseif (isset(STATUS[$status])) { $where[] = 'c.status = ?'; $params[] = $status; }

    if (($_GET['periodo'] ?? '') === 'hoje') $where[] = 'DATE(c.criado_em) = CURDATE()';
    // Mesma regra do card do painel: idade só conta com o chamado na mão da Newsiga (Fernando, 16/12/2026)
    if ($idade = get_int('idade')) { $where[] = "c.status IN ('novo','em_atendimento') AND c.criado_em <= NOW() - INTERVAL ? DAY"; $params[] = $idade; }
    // Card "Resolvem sozinhos amanhã": mesma conta do painel (painel-dados.php)
    if (($_GET['resolvem'] ?? '') === 'amanha') {
        $where[] = "c.status = 'aguardando' AND (c.justificativa IS NULL OR c.justificativa = 'retorno_cliente') AND c.aguardando_desde <= NOW() - INTERVAL ? DAY";
        $params[] = max(0, (int) parametro('prazo_aguardando_dias', '5') - 1);
    }

    foreach (['empresa_id' => 'c.empresa_id', 'responsavel_id' => 'c.responsavel_id', 'servico_id' => 'c.servico_id'] as $campo => $coluna) {
        if ($v = get_int($campo)) { $where[] = "$coluna = ?"; $params[] = $v; }
    }
}

// Busca: número exato, assunto ou texto das ações (internas só para a equipe)
$busca = trim((string) ($_GET['busca'] ?? ''));
if ($busca !== '') {
    if (ctype_digit($busca)) {
        $where[] = 'c.id = ?';
        $params[] = (int) $busca;
    } else {
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $busca) . '%';
        $where[] = '(c.assunto LIKE ? OR EXISTS (SELECT 1 FROM chamado_acoes a WHERE a.chamado_id = c.id AND a.texto_html LIKE ?'
                 . (eh_equipe() ? '' : ' AND a.publica = 1') . '))';
        array_push($params, $like, $like);
    }
}

// Ordem pela coluna clicada (Felipe, 16/12/2026). Sem responsável vai para o fim em qualquer sentido.
$colunas = [
    'ticket'      => 'c.id',
    'status'      => "FIELD(c.status, 'novo', 'em_atendimento', 'aguardando', 'resolvido', 'fechado', 'cancelado')",
    'urgencia'    => "FIELD(c.urgencia, 'baixa', 'media', 'alta', 'urgente')",
    'responsavel' => 'r.nome IS NULL, r.nome',
    'aberto'      => 'c.criado_em',
    'atualizado'  => 'COALESCE(c.ultima_acao_em, c.criado_em)',
];
$legado = ['antigos' => ['aberto', 'ASC'], 'parados' => ['atualizado', 'ASC']];
[$col, $dir] = $legado[$_GET['ordem'] ?? ''] ?? [$_GET['ordem'] ?? 'atualizado', strtolower($_GET['dir'] ?? '') === 'asc' ? 'ASC' : 'DESC'];
if (!isset($colunas[$col])) [$col, $dir] = ['atualizado', 'DESC'];
$ordem = ($col === 'responsavel' ? "r.nome IS NULL, r.nome $dir" : "{$colunas[$col]} $dir") . ", c.id $dir";

$porPagina = 50;
$pagina = max(1, get_int('pagina') ?? 1);
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

try {
    $db = getDb();
    $st = $db->prepare("SELECT COUNT(*) FROM chamados c $sqlWhere");
    $st->execute($params);
    $total = (int) $st->fetchColumn();

    $st = $db->prepare("SELECT c.id, c.assunto, c.solicitante_id, c.criado_em, c.ultima_acao_em, c.status, c.justificativa, c.urgencia,
                               " . (eh_equipe() ? 'c.cliente_respondeu_em' : 'NULL AS cliente_respondeu_em') . ",
                               DATEDIFF(CURDATE(), DATE(c.criado_em)) AS dias_aberto,
                               DATEDIFF(CURDATE(), DATE(COALESCE(c.ultima_acao_em, c.criado_em))) AS dias_parado,
                               e.nome AS empresa, s.nome AS solicitante, sv.nome AS servico, ca.nome AS categoria,
                               r.nome AS responsavel, eq.nome AS equipe, dp.nome AS departamento
                        FROM chamados c
                        JOIN empresas e ON e.id = c.empresa_id
                        JOIN usuarios s ON s.id = c.solicitante_id
                        LEFT JOIN servicos sv ON sv.id = c.servico_id
                        LEFT JOIN categorias ca ON ca.id = c.categoria_id
                        LEFT JOIN usuarios r ON r.id = c.responsavel_id
                        LEFT JOIN equipes eq ON eq.id = c.equipe_id
                        LEFT JOIN departamentos dp ON dp.id = c.departamento_id
                        $sqlWhere
                        ORDER BY $ordem
                        LIMIT $porPagina OFFSET " . (($pagina - 1) * $porPagina));
    $st->execute($params);
    $linhas = $st->fetchAll();
    foreach ($linhas as &$l) {
        // Com a justificativa: o cliente e a equipe veem se o Aguardando é do cliente ou da TOTVS (Felipe, 13/12/2026)
        $l['status_rotulo'] = rotulo_status($l['status'], $l['justificativa']);
        $l['justificativa_rotulo'] = JUSTIFICATIVAS[$l['justificativa'] ?? ''] ?? '';
    }
    responder(['sucesso' => true, 'total' => $total, 'pagina' => $pagina, 'por_pagina' => $porPagina, 'chamados' => $linhas]);
} catch (Throwable $e) {
    falha($e, 'Falha ao listar os chamados');
}
