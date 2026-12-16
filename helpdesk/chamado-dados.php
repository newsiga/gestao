<?php
/**
 * Um chamado com ações, anexos, cópias e histórico (GET id).
 * Cliente: só ações públicas, sem apontamentos e sem "cobrar do cliente".
 */
require_once __DIR__ . '/api.php';

$id = get_int('id');
$chamado = $id ? carregar_chamado($id) : null;
if (!$chamado || !pode_ver_chamado($chamado)) {
    responder(['erro' => 'Chamado não encontrado.'], 404);
}

try {
    $db = getDb();
    $equipe = eh_equipe();

    $st = $db->prepare('SELECT e.nome AS empresa, s.nome AS solicitante, s.email AS solicitante_email,
                               d.nome AS departamento, sv.nome AS servico, ca.nome AS categoria,
                               r.nome AS responsavel, eq.nome AS equipe
                        FROM chamados c
                        JOIN empresas e ON e.id = c.empresa_id
                        JOIN usuarios s ON s.id = c.solicitante_id
                        LEFT JOIN departamentos d ON d.id = c.departamento_id
                        LEFT JOIN servicos sv ON sv.id = c.servico_id
                        LEFT JOIN categorias ca ON ca.id = c.categoria_id
                        LEFT JOIN usuarios r ON r.id = c.responsavel_id
                        LEFT JOIN equipes eq ON eq.id = c.equipe_id
                        WHERE c.id = ?');
    $st->execute([$id]);
    $dados = array_merge($chamado, $st->fetch());
    $dados['status_rotulo'] = rotulo_status($chamado['status'], $chamado['justificativa']);
    unset($dados['token_resposta']);
    // Resposta do cliente vista: o responsável (ou qualquer um da equipe, se não houver) abriu o ticket
    if ($equipe && !empty($chamado['cliente_respondeu_em'])
        && ($chamado['responsavel_id'] === null || (int) $chamado['responsavel_id'] === (int) usuario()['id'])) {
        $db->prepare('UPDATE chamados SET cliente_respondeu_em = NULL WHERE id = ?')->execute([$id]);
    }
    if (!$equipe) unset($dados['cliente_respondeu_em']);
    // "Cobrar do cliente" saiu em 15/12/2026 (HD-35). Contrato: informação comercial, só para o administrador.
    unset($dados['cobrar_cliente']);
    if (!eh_admin()) unset($dados['crm_contrato_id']);

    // Ações (cliente: só públicas) com o tipo do autor, para colorir as da equipe
    $st = $db->prepare('SELECT a.id, a.publica, a.texto_html, a.origem, a.criado_em, a.autor_id,
                               COALESCE(u.nome, er.remetente) AS autor, u.tipo AS autor_tipo
                        FROM chamado_acoes a LEFT JOIN usuarios u ON u.id = a.autor_id
                        LEFT JOIN emails_recebidos er ON er.id = a.email_recebido_id AND a.autor_id IS NULL
                        WHERE a.chamado_id = ?' . ($equipe ? '' : ' AND a.publica = 1') . '
                        ORDER BY a.criado_em, a.id');
    $st->execute([$id]);
    $acoes = $st->fetchAll();

    $anexosPorAcao = [];
    if ($acoes) {
        $ids = array_column($acoes, 'id');
        $st = $db->prepare('SELECT id, acao_id, nome_original, mime, tamanho FROM anexos WHERE acao_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id');
        $st->execute($ids);
        foreach ($st->fetchAll() as $an) $anexosPorAcao[$an['acao_id']][] = $an;
    }
    foreach ($acoes as &$a) {
        $a['anexos'] = $anexosPorAcao[$a['id']] ?? [];
        $a['da_equipe'] = in_array($a['autor_tipo'], ['consultor', 'admin'], true);
        if (!$equipe) unset($a['autor_tipo']);
    }
    unset($a);

    $st = $db->prepare('SELECT email FROM chamado_copias WHERE chamado_id = ? ORDER BY id');
    $st->execute([$id]);
    $copias = $st->fetchAll(PDO::FETCH_COLUMN);

    $st = $db->prepare("SELECT h.campo, h.valor_anterior, h.valor_novo, h.motivo, h.criado_em, COALESCE(u.nome, 'Sistema') AS autor
                        FROM chamado_historico h LEFT JOIN usuarios u ON u.id = h.autor_id
                        WHERE h.chamado_id = ?" . ($equipe
                            // Histórico só com o que importa: status, apontamentos, cobrança (e e-mails, fase 3).
                            // Mudança de classificação não aparece (Felipe, 12/12/2026).
                            ? " AND h.campo IN ('status','apontamento','cobrar_cliente','email')"
                            : " AND h.campo IN ('status','responsavel')") . '
                        ORDER BY h.criado_em, h.id');
    $st->execute([$id]);
    $historico = $st->fetchAll();

    // Cliente pode concordar/discordar? Resolvido e sem resposta depois da resolução
    $aguardandoAprovacao = false;
    if ($chamado['status'] === 'resolvido') {
        $st = $db->prepare('SELECT 1 FROM aprovacoes_resolucao WHERE chamado_id = ? AND resposta IS NOT NULL AND respondido_em >= ?');
        $st->execute([$id, $chamado['resolvido_em']]);
        $aguardandoAprovacao = !$st->fetchColumn();
    }

    $r = ['sucesso' => true, 'chamado' => $dados, 'acoes' => $acoes, 'copias' => $copias,
          'historico' => $historico, 'aguardando_aprovacao' => $aguardandoAprovacao,
          'pode_responder' => !in_array($chamado['status'], ['fechado', 'cancelado'], true),
          'editavel' => in_array($chamado['status'], STATUS_PENDENTES, true)];

    if ($equipe) {
        $st = $db->prepare('SELECT ap.id, ap.acao_id, ap.data, ap.inicio, ap.fim, ap.minutos, ap.consultor_id, t.nome AS tipo_hora, u.nome AS consultor
                            FROM apontamentos ap JOIN tipos_hora t ON t.id = ap.tipo_hora_id JOIN usuarios u ON u.id = ap.consultor_id
                            WHERE ap.chamado_id = ? ORDER BY ap.data, ap.inicio, ap.id');
        $st->execute([$id]);
        $r['apontamentos'] = $st->fetchAll();
    }
    responder($r);
} catch (Throwable $e) {
    falha($e, 'Falha ao carregar o chamado');
}
