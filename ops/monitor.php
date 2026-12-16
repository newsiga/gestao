<?php
/**
 * Monitoramento do ecossistema Newsiga (HD-12). Roda pelo cron da Hostgator a cada 15 minutos:
 *   7,22,37,52 * * * * /usr/local/bin/php /home2/hgnew010/repos/gestao/ops/monitor.php >> /home2/hgnew010/logs/monitor.log 2>&1
 *
 * Confere: backup da noite, crons do helpdesk (marca de execução em ~/monitor-newsiga), fechamento
 * mensal do CRM (dia 1º), fila de e-mail (erro ou travada), bancos do helpdesk e do CRM e as páginas
 * do helpdesk, CRM e site. Manda e-mail aos administradores do helpdesk só quando um problema
 * aparece ou se resolve, e um lembrete por dia enquanto continuar. Estado em ~/monitor-newsiga/estado.json.
 *
 * Fora do ar de verdade (servidor parado) este script também para: isso fica com um monitor externo.
 * Opção --simular: mostra os problemas, sem mandar e-mail nem gravar o estado.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Somente pela linha de comando.');
}

$home = getenv('HOME') ?: dirname(__DIR__, 3);
$raiz = dirname(__DIR__);
$pasta = "$home/monitor-newsiga";
$simular = in_array('--simular', $argv, true);
const LEMBRETE_HORAS = 24;

function registrar(string $msg): void
{
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
}

/** Horas desde a última modificação do arquivo (null se não existe). */
function horas_desde(string $arquivo): ?float
{
    clearstatcache(true, $arquivo);
    return is_file($arquivo) ? (time() - filemtime($arquivo)) / 3600 : null;
}

function http_codigo(string $url): int
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'newsiga-monitor']);
    curl_exec($ch);
    $c = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $c;
}

/** Testa o banco do CRM num processo separado (o config usa os mesmos nomes de constante do helpdesk). */
function banco_crm_ok(string $config): bool
{
    $codigo = 'require ' . var_export($config, true) . '; try { new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS); echo "ok"; } catch (Throwable $e) { echo "erro"; }';
    return trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($codigo) . ' 2>/dev/null')) === 'ok';
}

@mkdir($pasta, 0700, true);
$problemas = [];   // chave => descrição

// 1. Backup da noite
$b = json_decode((string) @file_get_contents("$home/backups-newsiga/ultimo-backup.json"), true);
if (!$b) {
    $problemas['backup'] = 'Não há registro de backup (~/backups-newsiga/ultimo-backup.json).';
} elseif (empty($b['ok'])) {
    $problemas['backup'] = 'O último backup terminou com erro: ' . implode('; ', $b['erros'] ?? []);
} elseif (time() - strtotime($b['data']) > 26 * 3600) {
    $problemas['backup'] = 'O backup não roda desde ' . date('d/m H:i', strtotime($b['data'])) . ' (devia rodar todo dia às 3h).';
}

// 2. Crons do helpdesk (cada um grava sua marca ao rodar)
foreach (['cron-status' => [2.2, 'prazos automáticos (de hora em hora)'], 'cron-email' => [0.6, 'envio de reserva da fila de e-mail (a cada 15 min)']] as $nome => [$limite, $rotulo]) {
    $h = horas_desde("$pasta/$nome.ok");
    if ($h === null) $problemas["cron:$nome"] = "O cron de $rotulo ainda não registrou nenhuma execução.";
    elseif ($h > $limite) $problemas["cron:$nome"] = sprintf('O cron de %s não roda há %.1f h.', $rotulo, $h);
}

// 3. Fechamento mensal do CRM: roda dia 1º às 6h
if (date('j') === '1' && (int) date('G') >= 7) {
    $log = "$home/logs/fechamento-cron.log";
    clearstatcache(true, $log);
    if (!is_file($log) || filemtime($log) < strtotime('today 05:55')) {
        $problemas['fechamento'] = 'O fechamento mensal do CRM (cron do dia 1º às 6h) não rodou hoje. Ver ~/logs/fechamento-cron.log.';
    }
}

// 4. Banco e fila de e-mail do helpdesk
$db = null;
try {
    require_once "$raiz/helpdesk/email-envio.php";
    $db = getDb();
    $erros = (int) $db->query("SELECT COUNT(*) FROM fila_email WHERE status = 'erro' AND criado_em >= NOW() - INTERVAL 1 DAY")->fetchColumn();
    if ($erros) $problemas['email:erro'] = "$erros e-mail(s) com erro de envio nas últimas 24 h. Ver o histórico dos chamados ou a tabela fila_email.";
    $presos = (int) $db->query("SELECT COUNT(*) FROM fila_email WHERE status = 'pendente' AND enviar_apos < NOW() - INTERVAL 40 MINUTE")->fetchColumn();
    if ($presos) $problemas['email:fila'] = "$presos e-mail(s) parados na fila há mais de 40 minutos.";
} catch (Throwable $e) {
    $problemas['banco:helpdesk'] = 'O banco do helpdesk não responde: ' . $e->getMessage();
}
if (!banco_crm_ok("$raiz/config-crm.php")) $problemas['banco:crm'] = 'O banco do CRM não responde.';

// 5. Páginas (o servidor responde, mas pode dar erro de PHP ou de banco)
$paginas = [
    'helpdesk' => [(defined('BASE_URL') && BASE_URL ? rtrim(BASE_URL, '/') : 'https://helpdesk.newsiga.com.br') . '/login.php', [200]],
    'crm'      => ['https://crm.newsiga.com.br/', [200, 301, 302]],
    'site'     => ['https://newsiga.com.br/', [200, 301, 302]],
];
foreach ($paginas as $nome => [$url, $esperados]) {
    $c = http_codigo($url);
    if (!in_array($c, $esperados, true)) $problemas["site:$nome"] = "$url respondeu " . ($c ?: 'sem resposta') . '.';
}

// Compara com o estado anterior: avisa o que apareceu, o que resolveu e lembra uma vez por dia
$arqEstado = "$pasta/estado.json";
$estado = json_decode((string) @file_get_contents($arqEstado), true) ?: ['ativos' => [], 'lembrete' => 0];
$novos = array_diff_key($problemas, $estado['ativos']);
$resolvidos = array_diff_key($estado['ativos'], $problemas);
$lembrar = $problemas && !$novos && time() - (int) $estado['lembrete'] >= LEMBRETE_HORAS * 3600;

foreach ($problemas as $k => $p) registrar("PROBLEMA $k: $p");
if (!$problemas) registrar('Tudo certo.');
if ($simular) exit($problemas ? 1 : 0);

if ($novos || $resolvidos || $lembrar) {
    $linhas = [];
    if ($novos) { $linhas[] = 'Problemas novos:'; foreach ($novos as $p) $linhas[] = "  • $p"; $linhas[] = ''; }
    $continuam = array_diff_key($problemas, $novos);
    if ($continuam) { $linhas[] = 'Continuam:'; foreach ($continuam as $p) $linhas[] = "  • $p"; $linhas[] = ''; }
    if ($resolvidos) { $linhas[] = 'Resolvidos:'; foreach ($resolvidos as $p) $linhas[] = "  ✓ $p"; $linhas[] = ''; }
    $linhas[] = 'Conferido em ' . date('d/m/Y H:i') . ' pelo monitoramento (ops/monitor.php). Log: ~/logs/monitor.log';
    $assunto = $problemas ? '[Monitor Newsiga] ' . count($problemas) . ' problema(s): ' . mb_substr(reset($problemas), 0, 80) : '[Monitor Newsiga] Tudo resolvido';

    $para = [];
    try {
        if ($db) $para = $db->query("SELECT email FROM usuarios WHERE tipo = 'admin' AND status = 'ativo'")->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {}
    if (!$para && defined('EMAIL_TESTE_PARA') && EMAIL_TESTE_PARA) $para = [EMAIL_TESTE_PARA];
    $texto = implode("\n", $linhas);
    $enviado = false;
    if ($para && defined('POSTMARK_SERVER_TOKEN') && function_exists('enviar_postmark')) {
        [$enviado, $detalhe] = enviar_postmark(['From' => email_remetente(), 'To' => implode(',', $para), 'Subject' => $assunto,
            'TextBody' => $texto, 'MessageStream' => 'outbound']);
        if (!$enviado) registrar("Postmark recusou o alerta: $detalhe");
    }
    // Reserva: e-mail do próprio servidor, caso o Postmark (ou o banco) seja o problema
    if (!$enviado && $para) $enviado = @mail(implode(',', $para), $assunto, $texto, "Content-Type: text/plain; charset=UTF-8\r\n");
    registrar(($enviado ? 'Alerta enviado' : 'ALERTA NÃO ENVIADO') . ' para ' . (implode(', ', $para) ?: 'ninguém') . ": $assunto");
    if ($problemas && ($novos || $lembrar)) $estado['lembrete'] = time();
}
$estado['ativos'] = $problemas;
file_put_contents($arqEstado, json_encode($estado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
exit($problemas ? 1 : 0);
