<?php
/**
 * Envio de reserva da fila de e-mails. Roda pelo cron da Hostgator:
 *   * /15 * * * * /usr/local/bin/php /home2/hgnew010/repos/gestao/helpdesk/cron-email.php >> /home2/hgnew010/helpdesk-email.log 2>&1
 *
 * Os e-mails normais saem logo depois da tela gravar (email-envio.php). Aqui saem os
 * atrasados de propósito (consultor responsável, email_atribuicao_minutos), as novas
 * tentativas e o que a tela não conseguiu enviar.
 *
 * - Só envia com EMAIL_MODO 'teste' ou 'producao' (ver email.php). Desligado: os
 *   pendentes viram "suspenso" e nada sai, para não disparar e-mail velho quando
 *   o envio for ligado.
 * - Até 5 tentativas, com intervalo crescente (5, 10, 15, 20 min). Erro definitivo
 *   do Postmark (endereço inválido ou bloqueado) não tenta de novo.
 * - Cada envio (ou erro final) entra no histórico do chamado.
 *
 * Opção --simular: mostra o que enviaria, sem enviar nem gravar.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Somente pela linha de comando.');
}

require_once __DIR__ . '/email-envio.php';

$simular = in_array('--simular', $argv, true);

function registrar(string $msg): void
{
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
}

// Uma execução do cron por vez (o envio pode demorar). O envio da tela não usa esta
// trava: a reserva de cada linha (reservar_email) evita e-mail em dobro.
$trava = fopen(sys_get_temp_dir() . '/helpdesk-cron-email.lock', 'c');
if (!$trava || !flock($trava, LOCK_EX | LOCK_NB)) exit(0);

// Marca de execução para o monitoramento (ops/monitor.php, HD-12)
$pastaMonitor = (getenv('HOME') ?: dirname(__DIR__, 3)) . '/monitor-newsiga';
@mkdir($pastaMonitor, 0700, true);
@touch("$pastaMonitor/cron-email.ok");

$db = getDb();
$modo = email_modo();

if ($modo === 'desligado') {
    if (!$simular) {
        $n = $db->exec("UPDATE fila_email SET status = 'suspenso', erro = 'Envio de e-mail desligado' WHERE status = 'pendente'");
        if ($n) registrar("$n e-mail(s) suspenso(s): envio desligado (EMAIL_MODO).");
    }
    exit(0);
}

processar_fila($db, $modo, null, $simular, 'registrar');
