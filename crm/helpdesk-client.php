<?php
/**
 * Horas do helpdesk para o fechamento (HD-02), no lugar do Movidesk a partir de 01/2027.
 *
 * Corte por competência: até 12/2026 o fechamento continua lendo o Movidesk; a partir de
 * HELPDESK_INICIO_COMPETENCIA, lê o helpdesk. Assim nenhuma hora é contada duas vezes
 * (os apontamentos trazidos do Movidesk na migração ficam de fora no próprio helpdesk).
 *
 * Config (config-crm.php): HELPDESK_URL (padrão https://helpdesk.newsiga.com.br) e
 * HELPDESK_CRM_CHAVE, a mesma do config-helpdesk.php.
 */

// Um teste pode definir antes uma competência anterior, para simular com as horas do piloto.
if (!defined('HELPDESK_INICIO_COMPETENCIA')) define('HELPDESK_INICIO_COMPETENCIA', '2027-01');

/** A competência é fechada com as horas do helpdesk? */
function usa_horas_helpdesk(string $competencia): bool
{
    return $competencia >= HELPDESK_INICIO_COMPETENCIA;
}

/**
 * Resposta do helpdesk para a competência (uma consulta por competência e requisição): fornecedores_vinculados
 * e linhas [crm_cliente_id, empresa, crm_fornecedor_id, consultor, tipo_hora, minutos, apontamentos].
 */
function helpdesk_dados(string $competencia): array
{
    static $cache = [];
    if (isset($cache[$competencia])) return $cache[$competencia];

    $chave = defined('HELPDESK_CRM_CHAVE') ? (string) HELPDESK_CRM_CHAVE : '';
    if ($chave === '') {
        throw new RuntimeException('Integração com o helpdesk não configurada (HELPDESK_CRM_CHAVE).');
    }
    $base = defined('HELPDESK_URL') && HELPDESK_URL ? rtrim((string) HELPDESK_URL, '/') : 'https://helpdesk.newsiga.com.br';
    $url = $base . '/horas-crm.php?' . http_build_query(['competencia' => $competencia, 'chave' => $chave]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => ['Accept: application/json']]);
    $corpo = curl_exec($ch);
    $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erro = curl_error($ch);
    curl_close($ch);

    $dados = is_string($corpo) ? json_decode($corpo, true) : null;
    if ($codigo !== 200 || !is_array($dados) || empty($dados['sucesso'])) {
        $motivo = is_array($dados) && isset($dados['erro']) ? $dados['erro'] : ($erro ?: "HTTP $codigo");
        throw new RuntimeException("não consegui ler as horas do helpdesk ($motivo)");
    }
    return $cache[$competencia] = $dados;
}

/** Linhas de horas (ver helpdesk_dados) da competência. */
function helpdesk_linhas_horas(string $competencia): array
{
    return helpdesk_dados($competencia)['linhas'] ?? [];
}

/**
 * Horas por consultor e cliente, para o fechamento de consultores, com chaves por id:
 * consultor 'f<id do fornecedor>' (sem vínculo: 'n:<nome>'), cliente 'c<id do cliente>'
 * (empresa sem cliente no CRM, como demanda interna: 'e:<nome>').
 *
 * @return array{consultores: array<string, array{nome: string, clientes: array<string, float>}>, nomes_cliente: array<string, string>, vinculados: int[], clientes: int[]}
 */
function helpdesk_horas_por_consultor(string $competencia): array
{
    $dados = helpdesk_dados($competencia);
    $consultores = []; $nomes = [];
    foreach ($dados['linhas'] ?? [] as $l) {
        $kf = $l['crm_fornecedor_id'] ? 'f' . (int) $l['crm_fornecedor_id'] : 'n:' . $l['consultor'];
        $kc = $l['crm_cliente_id'] ? 'c' . (int) $l['crm_cliente_id'] : 'e:' . $l['empresa'];
        $nomes[$kc] = $l['empresa'];
        $consultores[$kf]['nome'] = $l['consultor'];
        $consultores[$kf]['clientes'][$kc] = ($consultores[$kf]['clientes'][$kc] ?? 0.0) + (int) $l['minutos'] / 60;
    }
    return ['consultores' => $consultores, 'nomes_cliente' => $nomes, 'vinculados' => array_map('intval', $dados['fornecedores_vinculados'] ?? []),
            'clientes' => array_map('intval', $dados['clientes_vinculados'] ?? [])];
}

/** Horas (decimais, precisão completa) de um cliente do CRM na competência, de qualquer tipo de hora. */
function helpdesk_horas_cliente(int $clienteId, string $competencia): float
{
    $minutos = 0;
    foreach (helpdesk_linhas_horas($competencia) as $l) {
        if ((int) $l['crm_cliente_id'] === $clienteId) $minutos += (int) $l['minutos'];
    }
    return $minutos / 60;
}
