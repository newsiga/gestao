<?php
/**
 * Horas apontadas no helpdesk numa competência, para o fechamento do CRM (HD-02). Só leitura.
 *   GET horas-crm.php?competencia=2027-01&chave=<HELPDESK_CRM_CHAVE>
 *
 * Devolve as horas somadas por cliente do CRM, consultor (fornecedor do CRM) e tipo de hora, e os
 * fornecedores do CRM ligados a alguém da equipe (para o CRM saber quem tem as horas no helpdesk).
 * Os vínculos são por id: empresas.crm_cliente_id e usuarios.crm_fornecedor_id (vazio = sem vínculo,
 * vai com o nome para o CRM mostrar). Ficam de fora os apontamentos trazidos do Movidesk
 * (movidesk_id preenchido): esses já foram faturados e pagos por lá.
 * A data de corte (o CRM só lê o helpdesk a partir de 01/2027) fica no CRM.
 */
require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');

function responder_crm(int $http, array $dados): void
{
    http_response_code($http);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

$chave = defined('HELPDESK_CRM_CHAVE') ? (string) HELPDESK_CRM_CHAVE : '';
if ($chave === '' || strpos($chave, 'troque') === 0) responder_crm(503, ['erro' => 'Consulta do CRM não configurada.']);
if (!hash_equals($chave, (string) ($_GET['chave'] ?? ''))) responder_crm(401, ['erro' => 'Não autorizado.']);

$competencia = (string) ($_GET['competencia'] ?? '');
if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $competencia)) responder_crm(422, ['erro' => 'Competência inválida (AAAA-MM).']);
$inicio = $competencia . '-01';
$fim = date('Y-m-d', strtotime($inicio . ' +1 month'));

try {
    $db = getDb();
    $vinculados = array_map('intval', $db->query("SELECT DISTINCT crm_fornecedor_id FROM usuarios
        WHERE tipo IN ('consultor','admin') AND crm_fornecedor_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN));
    // Clientes do CRM com empresa no helpdesk: os outros (ex: Hubvision, MobCode) ficam com valor digitado no CRM
    $clientes = array_map('intval', $db->query("SELECT DISTINCT crm_cliente_id FROM empresas WHERE crm_cliente_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN));
    $st = $db->prepare(
        "SELECT e.crm_cliente_id, e.nome AS empresa, u.crm_fornecedor_id, u.nome AS consultor, th.nome AS tipo_hora,
                SUM(a.minutos) AS minutos, COUNT(*) AS apontamentos
         FROM apontamentos a
         JOIN chamados c ON c.id = a.chamado_id
         JOIN empresas e ON e.id = c.empresa_id
         JOIN usuarios u ON u.id = a.consultor_id
         JOIN tipos_hora th ON th.id = a.tipo_hora_id
         WHERE a.data >= ? AND a.data < ? AND a.movidesk_id IS NULL
         GROUP BY e.crm_cliente_id, e.nome, u.crm_fornecedor_id, u.nome, th.nome
         ORDER BY e.nome, u.nome, th.nome");
    $st->execute([$inicio, $fim]);
    $linhas = array_map(fn($r) => [
        'crm_cliente_id'    => $r['crm_cliente_id'] !== null ? (int) $r['crm_cliente_id'] : null,
        'empresa'           => $r['empresa'],
        'crm_fornecedor_id' => $r['crm_fornecedor_id'] !== null ? (int) $r['crm_fornecedor_id'] : null,
        'consultor'         => $r['consultor'],
        'tipo_hora'         => $r['tipo_hora'],
        'minutos'           => (int) $r['minutos'],
        'apontamentos'      => (int) $r['apontamentos'],
    ], $st->fetchAll());
    responder_crm(200, ['sucesso' => true, 'competencia' => $competencia, 'fornecedores_vinculados' => $vinculados, 'clientes_vinculados' => $clientes, 'linhas' => $linhas]);
} catch (Throwable $e) {
    error_log('horas-crm: ' . $e->getMessage());
    responder_crm(500, ['erro' => 'Falha ao ler as horas do helpdesk.']);
}
