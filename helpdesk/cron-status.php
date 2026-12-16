<?php
/**
 * Prazos automáticos de status. Roda pelo cron da Hostgator, de hora em hora:
 *   0 * * * * /usr/local/bin/php /home2/hgnew010/repos/gestao/helpdesk/cron-status.php >> /home2/hgnew010/helpdesk-cron.log 2>&1
 *
 * 1. Aguardando » Retorno do cliente (não Chamado TOTVS) há prazo_aguardando_dias ou mais (dias corridos):
 *    vira Resolvido, com o histórico "Encerrado por falta de interação". Sem e-mail
 *    (decisão do Felipe, 11/12/2026).
 * 2. Resolvido há prazo_fechamento_dias ou mais: vira Fechado.
 * Prazo 0 (ou vazio) desliga a regra. Os dois prazos ficam em Cadastros › Parâmetros.
 *
 * Opção --simular: só lista o que faria, sem gravar nada.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Somente pela linha de comando.');
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/comum.php';

$simular = in_array('--simular', $argv, true);
$db = getDb();

function registrar(string $msg): void
{
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
}

/** Aplica a mudança chamado a chamado, cada um na própria transação. */
function processar(PDO $db, string $sql, int $dias, string $novo, string $motivo, bool $simular): int
{
    $st = $db->prepare($sql);
    $st->execute([$dias]);
    $ids = $st->fetchAll(PDO::FETCH_COLUMN);
    $feitos = 0;
    foreach ($ids as $id) {
        if ($simular) { registrar("simulação: #$id → $novo ($motivo)"); continue; }
        try {
            $db->beginTransaction();
            // Relê com trava: o cliente pode ter respondido entre a consulta e agora
            $c = $db->prepare('SELECT * FROM chamados WHERE id = ? FOR UPDATE');
            $c->execute([$id]);
            $chamado = $c->fetch();
            $aindaVale = $chamado && (
                ($novo === 'resolvido' && aguarda_cliente($chamado) && $chamado['aguardando_desde'] && strtotime($chamado['aguardando_desde']) <= strtotime("-$dias days")) ||
                ($novo === 'fechado' && $chamado['status'] === 'resolvido' && $chamado['resolvido_em'] && strtotime($chamado['resolvido_em']) <= strtotime("-$dias days"))
            );
            if ($aindaVale) {
                mudar_status($chamado, $novo, null, null, $motivo);
                $feitos++;
                registrar("#$id → $novo ($motivo)");
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            registrar("ERRO no chamado #$id: " . $e->getMessage());
        }
    }
    return $feitos;
}

try {
    $prazoAguardando = (int) parametro('prazo_aguardando_dias', '5');
    $prazoFechamento = (int) parametro('prazo_fechamento_dias', '5');
    $resolvidos = $fechados = 0;

    if ($prazoAguardando > 0) {
        $resolvidos = processar($db,
            "SELECT id FROM chamados WHERE " . SQL_AGUARDA_CLIENTE . " AND aguardando_desde IS NOT NULL
             AND aguardando_desde <= NOW() - INTERVAL ? DAY ORDER BY id",
            $prazoAguardando, 'resolvido', 'Encerrado por falta de interação', $simular);
    }
    if ($prazoFechamento > 0) {
        $fechados = processar($db,
            "SELECT id FROM chamados WHERE status = 'resolvido' AND resolvido_em IS NOT NULL
             AND resolvido_em <= NOW() - INTERVAL ? DAY ORDER BY id",
            $prazoFechamento, 'fechado', "Fechado automaticamente após $prazoFechamento dias resolvido", $simular);
    }
    if ($resolvidos || $fechados) registrar("Resumo: $resolvidos resolvido(s), $fechados fechado(s).");
    if (!$simular) {
        // Marca de execução para o monitoramento (ops/monitor.php, HD-12)
        $pastaMonitor = (getenv('HOME') ?: dirname(__DIR__, 3)) . '/monitor-newsiga';
        @mkdir($pastaMonitor, 0700, true);
        @touch("$pastaMonitor/cron-status.ok");
    }
} catch (Throwable $e) {
    registrar('ERRO: ' . $e->getMessage());
    exit(1);
}
