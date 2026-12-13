<?php
/**
 * Envio da fila de e-mails pelo Postmark. Roda pelo cron da Hostgator, a cada minuto:
 *   * * * * * /usr/local/bin/php /home2/hgnew010/repos/gestao/helpdesk/cron-email.php >> /home2/hgnew010/helpdesk-email.log 2>&1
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

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/comum.php';
require_once __DIR__ . '/email.php';

const TENTATIVAS_MAX = 5;
const LOTE = 40;

$simular = in_array('--simular', $argv, true);

function registrar(string $msg): void
{
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
}

// Uma execução por vez (o envio pode passar de um minuto)
$trava = fopen(sys_get_temp_dir() . '/helpdesk-cron-email.lock', 'c');
if (!$trava || !flock($trava, LOCK_EX | LOCK_NB)) exit(0);

$db = getDb();
$modo = email_modo();

if ($modo === 'desligado') {
    if (!$simular) {
        $n = $db->exec("UPDATE fila_email SET status = 'suspenso', erro = 'Envio de e-mail desligado' WHERE status = 'pendente'");
        if ($n) registrar("$n e-mail(s) suspenso(s): envio desligado (EMAIL_MODO).");
    }
    exit(0);
}

/** Texto simples a partir do HTML (o Postmark envia as duas versões; ajuda contra spam). */
function texto_simples(string $html): string
{
    $t = preg_replace(['#<br\s*/?>#i', '#</p>|</div>|</tr>#i', '#<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>#i'], ["\n", "\n\n", '$2 ($1)'], $html);
    $t = html_entity_decode(strip_tags(preg_replace('#<(style|title)[^>]*>.*?</\1>#is', '', $t)), ENT_QUOTES, 'UTF-8');
    return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $t)));
}

/** Anexos da linha da fila no formato do Postmark. */
function anexos_postmark(PDO $db, ?string $json): array
{
    $lista = $json ? (json_decode($json, true) ?: []) : [];
    if (!$lista) return [];
    $st = $db->prepare('SELECT nome_original, arquivo, mime FROM anexos WHERE id = ?');
    $saida = [];
    foreach ($lista as $a) {
        $st->execute([(int) $a['id']]);
        $an = $st->fetch();
        if (!$an) continue;
        $conteudo = @file_get_contents(caminho_anexo($an['arquivo']));
        if ($conteudo === false) throw new RuntimeException('Anexo não encontrado no disco: ' . $an['nome_original']);
        $item = ['Name' => $an['nome_original'], 'Content' => base64_encode($conteudo), 'ContentType' => $an['mime']];
        if (!empty($a['cid'])) $item['ContentID'] = 'cid:' . $a['cid'];
        $saida[] = $item;
    }
    return $saida;
}

/** Envia pelo Postmark. Devolve [ok, MessageID ou erro, definitivo]. */
function enviar_postmark(array $msg): array
{
    $ch = curl_init('https://api.postmarkapp.com/email');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => ['Accept: application/json', 'Content-Type: application/json',
                                   'X-Postmark-Server-Token: ' . POSTMARK_SERVER_TOKEN],
        CURLOPT_POSTFIELDS     => json_encode($msg, JSON_UNESCAPED_UNICODE),
    ]);
    $corpo = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erroCurl = curl_error($ch);
    curl_close($ch);
    if ($corpo === false) return [false, 'Falha de conexão: ' . $erroCurl, false];

    $r = json_decode($corpo, true) ?: [];
    if ($http === 200 && (int) ($r['ErrorCode'] ?? -1) === 0) return [true, (string) ($r['MessageID'] ?? ''), false];
    $codigo = (int) ($r['ErrorCode'] ?? 0);
    // 300 e-mail inválido, 406 destinatário inativo (bounce/spam), 300-series de validação: não adianta repetir
    $definitivo = $http === 422 && in_array($codigo, [300, 406, 409, 411, 412, 413], true);
    return [false, "HTTP $http, código $codigo: " . ($r['Message'] ?? substr((string) $corpo, 0, 200)), $definitivo];
}

$st = $db->prepare("SELECT * FROM fila_email WHERE status = 'pendente' AND (enviar_apos IS NULL OR enviar_apos <= NOW())
                    ORDER BY id LIMIT " . LOTE);
$st->execute();
$fila = $st->fetchAll();

foreach ($fila as $e) {
    $para = $e['para'];
    $cc = $e['cc'];
    $assunto = $e['assunto'];
    if ($modo === 'teste') {
        $assunto = '[TESTE → ' . $para . ($cc ? '; cc ' . $cc : '') . '] ' . $assunto;
        $para = EMAIL_TESTE_PARA;
        $cc = null;
    }
    if ($simular) { registrar("simulação: fila #{$e['id']} ({$e['tipo']}) → $para" . ($cc ? " cc $cc" : '') . " · $assunto"); continue; }

    try {
        $msg = [
            'From'          => email_remetente(),
            'To'            => $para,
            'Subject'       => mb_substr($assunto, 0, 255),
            'HtmlBody'      => $e['corpo_html'],
            'TextBody'      => texto_simples($e['corpo_html']),
            'MessageStream' => 'outbound',
            'TrackOpens'    => false,
            'Tag'           => $e['tipo'],
        ];
        if ($cc) $msg['Cc'] = $cc;
        if ($e['reply_to']) $msg['ReplyTo'] = $e['reply_to'];
        $anexos = anexos_postmark($db, $e['anexos']);
        if ($anexos) $msg['Attachments'] = $anexos;

        [$ok, $info, $definitivo] = enviar_postmark($msg);
    } catch (Throwable $ex) {
        [$ok, $info, $definitivo] = [false, $ex->getMessage(), false];
    }

    $tentativas = (int) $e['tentativas'] + 1;
    $destino = $e['para'] . ($e['cc'] ? ', ' . $e['cc'] : '');
    if ($ok) {
        $db->prepare("UPDATE fila_email SET status = 'enviado', tentativas = ?, postmark_id = ?, erro = NULL, enviado_em = NOW(), para_original = ? WHERE id = ?")
           ->execute([$tentativas, $info, $modo === 'teste' ? 'teste → ' . EMAIL_TESTE_PARA : null, $e['id']]);
        if ($e['chamado_id']) {
            registrar_historico((int) $e['chamado_id'], 'email', 'fila:' . $e['id'], EMAIL_TIPOS[$e['tipo']] ?? $e['tipo'], null,
                mb_substr(($modo === 'teste' ? 'Teste, enviado a ' . EMAIL_TESTE_PARA . ' no lugar de ' : 'Enviado para ') . $destino, 0, 255));
        }
        registrar("fila #{$e['id']} ({$e['tipo']}) enviado → $para");
    } elseif ($definitivo || $tentativas >= TENTATIVAS_MAX) {
        $db->prepare("UPDATE fila_email SET status = 'erro', tentativas = ?, erro = ? WHERE id = ?")->execute([$tentativas, $info, $e['id']]);
        if ($e['chamado_id']) {
            registrar_historico((int) $e['chamado_id'], 'email', 'fila:' . $e['id'], EMAIL_TIPOS[$e['tipo']] ?? $e['tipo'], null,
                mb_substr('FALHOU para ' . $destino . ': ' . $info, 0, 255));
        }
        registrar("ERRO definitivo fila #{$e['id']}: $info");
    } else {
        $db->prepare('UPDATE fila_email SET tentativas = ?, erro = ?, enviar_apos = NOW() + INTERVAL ? MINUTE WHERE id = ?')
           ->execute([$tentativas, $info, $tentativas * 5, $e['id']]);
        registrar("tentativa $tentativas falhou, fila #{$e['id']}: $info");
    }
}
