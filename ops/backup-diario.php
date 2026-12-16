<?php
/**
 * Backup diário do ecossistema Newsiga (HD-10). Roda pelo cron da Hostgator às 3h:
 *   0 3 * * * /usr/local/bin/php /home2/hgnew010/repos/gestao/ops/backup-diario.php >> /home2/hgnew010/logs/backup.log 2>&1
 *
 * Fica fora das pastas servidas na web (helpdesk/ e crm/). Grava em ~/backups-newsiga/AAAA-MM-DD/:
 *   helpdesk.sql.gz          banco do helpdesk (config-helpdesk.php)
 *   crm.sql.gz               banco do CRM (config-crm.php)
 *   helpdesk-anexos.tar.gz   pasta ~/helpdesk-anexos
 * Confere cada arquivo (gzip íntegro e dump completo) e grava ~/backups-newsiga/ultimo-backup.json,
 * que o monitoramento (HD-12) lê. Guarda 14 dias e, além disso, o do dia 1º de cada mês por 6 meses.
 *
 * Restaurar: docs/ecossistema/backup.md. Atenção: as senhas da tela Acessos só voltam com a
 * ACESSOS_CHAVE do config-helpdesk.php, que não vai no backup.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Somente pela linha de comando.');
}

const DIAS_DIARIOS = 14;
const DIAS_MENSAIS = 186;

$home = getenv('HOME') ?: dirname(__DIR__, 3);
$raiz = __DIR__ . '/..';
$destinoBase = "$home/backups-newsiga";
$hoje = date('Y-m-d');
$destino = "$destinoBase/$hoje";

function registrar(string $msg): void
{
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
}

/** Lê as constantes de banco de um config num processo separado (os dois configs usam os mesmos nomes). */
function credenciais(string $arquivo): array
{
    if (!is_file($arquivo)) throw new RuntimeException("Config não encontrado: $arquivo");
    $codigo = 'require ' . var_export($arquivo, true) . '; echo json_encode([DB_HOST, DB_NAME, DB_USER, DB_PASS]);';
    $saida = shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($codigo) . ' 2>/dev/null');
    $c = json_decode((string) $saida, true);
    if (!is_array($c) || count($c) !== 4 || !$c[1]) throw new RuntimeException("Não consegui ler o banco de $arquivo");
    return $c;
}

function executar(string $cmd): void
{
    exec($cmd . ' 2>&1', $saida, $codigo);
    if ($codigo !== 0) throw new RuntimeException("Falhou ($codigo): " . trim(implode(' ', array_slice($saida, -3))));
}

/** mysqldump com a senha num arquivo temporário (0600), nunca na linha de comando. */
function exportar_banco(array $c, string $arquivoGz): void
{
    [$host, $nome, $usuario, $senha] = $c;
    $cnf = tempnam(sys_get_temp_dir(), 'bkp');
    chmod($cnf, 0600);
    file_put_contents($cnf, "[client]\nhost=\"$host\"\nuser=\"$usuario\"\npassword=\"" . addcslashes($senha, "\"\\") . "\"\n");
    $sql = substr($arquivoGz, 0, -3);
    try {
        executar('mysqldump --defaults-extra-file=' . escapeshellarg($cnf)
            . ' --single-transaction --quick --routines --triggers --no-tablespaces --default-character-set=utf8mb4 '
            . '--result-file=' . escapeshellarg($sql) . ' ' . escapeshellarg($nome));
    } finally {
        @unlink($cnf);
    }
    $fim = shell_exec('tail -c 200 ' . escapeshellarg($sql));
    if (!str_contains((string) $fim, 'Dump completed')) throw new RuntimeException("Dump de $nome incompleto");
    executar('gzip -f ' . escapeshellarg($sql));
}

$erros = [];
$arquivos = [];
registrar("Backup de $hoje em $destino");
if (!is_dir($destino) && !mkdir($destino, 0700, true)) {
    registrar('ERRO: não consegui criar a pasta de destino');
    exit(1);
}
@chmod($destinoBase, 0700);

$tarefas = [
    'helpdesk.sql.gz' => fn($f) => exportar_banco(credenciais("$raiz/config-helpdesk.php"), $f),
    'crm.sql.gz' => fn($f) => exportar_banco(credenciais("$raiz/config-crm.php"), $f),
    'helpdesk-anexos.tar.gz' => fn($f) => executar('tar -czf ' . escapeshellarg($f) . ' -C ' . escapeshellarg($home) . ' helpdesk-anexos'),
];
foreach ($tarefas as $nome => $tarefa) {
    $f = "$destino/$nome";
    try {
        $tarefa($f);
        executar('gzip -t ' . escapeshellarg($f));
        $arquivos[$nome] = filesize($f);
        registrar(sprintf('ok  %-24s %s KB', $nome, number_format($arquivos[$nome] / 1024, 0, ',', '.')));
    } catch (Throwable $e) {
        $erros[] = "$nome: " . $e->getMessage();
        registrar("ERRO $nome: " . $e->getMessage());
    }
}
foreach (glob("$destino/*") as $f) @chmod($f, 0600);

// Rotação: 14 dias; o do dia 1º fica 6 meses
$removidos = 0;
foreach (glob("$destinoBase/????-??-??", GLOB_ONLYDIR) as $pasta) {
    $dia = basename($pasta);
    $idade = (strtotime($hoje) - strtotime($dia)) / 86400;
    $limite = substr($dia, 8, 2) === '01' ? DIAS_MENSAIS : DIAS_DIARIOS;
    if ($idade > $limite) {
        exec('rm -rf ' . escapeshellarg($pasta));
        $removidos++;
    }
}

file_put_contents("$destinoBase/ultimo-backup.json", json_encode([
    'data' => date('c'), 'ok' => !$erros, 'pasta' => $hoje, 'arquivos' => $arquivos, 'erros' => $erros,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
registrar(($erros ? 'TERMINOU COM ERRO' : 'Concluído') . ($removidos ? " · $removidos backup(s) antigo(s) removido(s)" : ''));
exit($erros ? 1 : 0);
