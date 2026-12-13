<?php
/**
 * Horas apontadas no mês (GET, equipe), para a tela Horas (13/12/2026).
 * mes = AAAA-MM (padrão: mês atual); consultor_id: só o administrador escolhe
 * (vazio = todos); o consultor vê sempre as próprias horas.
 * formato=csv baixa a lista em planilha (separador ";", horas com vírgula).
 * "Cobrar do cliente" é informação comercial: só para o administrador.
 *
 * Serve para o consultor acompanhar as horas e para o Felipe conferir o fechamento
 * dos consultores, que no CRM ainda lê só o Movidesk (docs/helpdesk.md, "Horas").
 */
$PERFIL_API = 'equipe';
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/apontamentos.php';

$u = usuario();
$admin = eh_admin();
$mes = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) ($_GET['mes'] ?? '')) ? $_GET['mes'] : date('Y-m');
$consultorId = $admin ? get_int('consultor_id') : (int) $u['id'];
$ini = $mes . '-01';
$fim = date('Y-m-d', strtotime($ini . ' +1 month'));

try {
    $db = getDb();
    $where = 'ap.data >= ? AND ap.data < ?';
    $params = [$ini, $fim];
    if ($consultorId) { $where .= ' AND ap.consultor_id = ?'; $params[] = $consultorId; }

    $st = $db->prepare("SELECT ap.id, ap.data, ap.inicio, ap.fim, ap.minutos, ap.chamado_id, c.assunto, c.cobrar_cliente,
                               e.id AS empresa_id, e.nome AS empresa, t.nome AS tipo_hora, u.id AS consultor_id, u.nome AS consultor
                        FROM apontamentos ap
                        JOIN chamados c ON c.id = ap.chamado_id
                        JOIN empresas e ON e.id = c.empresa_id
                        JOIN tipos_hora t ON t.id = ap.tipo_hora_id
                        JOIN usuarios u ON u.id = ap.consultor_id
                        WHERE $where
                        ORDER BY ap.data, ap.inicio, ap.id");
    $st->execute($params);
    $linhas = $st->fetchAll();
    if (!$admin) foreach ($linhas as &$l) unset($l['cobrar_cliente']);
    unset($l);

    if (($_GET['formato'] ?? '') === 'csv') {
        $horas = fn(int $m) => number_format($m / 60, 2, ',', '');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="horas-' . $mes . ($consultorId ? '-' . $consultorId : '') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM: o Excel abre os acentos certos
        $cab = ['Data', 'Início', 'Fim', 'Horas', 'Duração', 'Consultor', 'Cliente', 'Chamado', 'Assunto', 'Tipo de hora'];
        if ($admin) $cab[] = 'Cobrar do cliente';
        fputcsv($out, $cab, ';');
        foreach ($linhas as $l) {
            $row = [date('d/m/Y', strtotime($l['data'])), substr((string) $l['inicio'], 0, 5), substr((string) $l['fim'], 0, 5),
                    $horas((int) $l['minutos']), formatar_minutos((int) $l['minutos']), $l['consultor'], $l['empresa'],
                    $l['chamado_id'], $l['assunto'], $l['tipo_hora']];
            if ($admin) $row[] = $l['cobrar_cliente'] ? 'Sim' : 'Não';
            fputcsv($out, $row, ';');
        }
        fclose($out);
        exit;
    }

    $r = ['sucesso' => true, 'mes' => $mes, 'admin' => $admin, 'consultor_id' => $consultorId, 'apontamentos' => $linhas];
    // Para o filtro do administrador: toda a equipe, inclusive quem foi desativado (horas antigas)
    if ($admin) {
        $r['consultores'] = $db->query("SELECT id, nome, status FROM usuarios WHERE tipo IN ('consultor','admin') ORDER BY nome")->fetchAll();
    }
    responder($r);
} catch (Throwable $e) {
    falha($e, 'Falha ao carregar as horas');
}
