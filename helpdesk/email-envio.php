<?php
/**
 * Envio da fila de e-mails pelo Postmark, usado em dois lugares:
 *  - logo depois da tela gravar (email.php agenda os e-mails novos para o fim da requisição);
 *  - pelo cron-email.php, de reserva: atrasados (consultor responsável), novas tentativas e
 *    o que a tela não conseguiu enviar.
 *
 * Os dois podem rodar ao mesmo tempo. Para o mesmo e-mail nunca sair duas vezes, cada linha
 * é reservada antes do envio: enviar_apos passa para daqui a 10 minutos, numa única UPDATE
 * que só acerta a linha se ela ainda estiver livre. Se o envio morrer no meio, o cron tenta
 * de novo depois desse prazo.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/comum.php';
require_once __DIR__ . '/email.php';

const ENVIO_TENTATIVAS_MAX = 5;
const ENVIO_RESERVA_MINUTOS = 10;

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

/** Reserva a linha para este processo. false: outro processo já pegou, ou ainda não é hora. */
function reservar_email(PDO $db, int $id): bool
{
    $st = $db->prepare("UPDATE fila_email SET enviar_apos = NOW() + INTERVAL " . ENVIO_RESERVA_MINUTOS . " MINUTE
                        WHERE id = ? AND status = 'pendente' AND (enviar_apos IS NULL OR enviar_apos <= NOW())");
    $st->execute([$id]);
    return $st->rowCount() === 1;
}

/**
 * Envia os e-mails pendentes que já estão na hora. $ids limita a essas linhas (envio logo
 * depois da tela); null pega a fila toda (cron). $log recebe uma linha por e-mail.
 */
/**
 * Modo teste com e-mails liberados (piloto de teste, 17/12/2026): sai de verdade para quem está no
 * parâmetro email_teste_liberados (lista separada por vírgula) ou é da equipe ativa.
 * Desde 18/12/2026 (Felipe), quem não está liberado só fica de fora: o e-mail sai para os liberados
 * (antes, um único endereço em cópia fora da lista desviava o e-mail inteiro, e o solicitante liberado
 * ficava sem receber). Sem nenhum liberado, vai só para EMAIL_TESTE_PARA, como antes.
 * Devolve [liberados, retirados], na ordem: Para primeiro, depois as cópias.
 */
function separar_liberados_teste(PDO $db, string $para, ?string $cc): array
{
    static $lista = null;
    if ($lista === null) {
        // Separados por vírgula, ponto e vírgula, espaço ou quebra de linha, como o campo "Em cópia" (18/12/2026)
        $lista = array_map('strtolower', preg_split('/[\s,;]+/', parametro('email_teste_liberados', ''), -1, PREG_SPLIT_NO_EMPTY));
        $equipe = $db->query("SELECT LOWER(email) FROM usuarios WHERE tipo IN ('consultor','admin') AND status = 'ativo'")->fetchAll(PDO::FETCH_COLUMN);
        $lista = array_flip(array_merge($lista, $equipe));
    }
    $todos = array_values(array_unique(array_filter(array_map(fn($x) => strtolower(trim($x)), explode(',', $para . ',' . (string) $cc)))));
    $liberados = array_values(array_filter($todos, fn($x) => isset($lista[$x])));
    return [$liberados, array_values(array_diff($todos, $liberados))];
}

function processar_fila(PDO $db, string $modo, ?array $ids = null, bool $simular = false, ?callable $log = null, int $lote = 40): void
{
    $log = $log ?? static function (string $m): void {};
    if ($modo === 'desligado') return;

    $sql = "SELECT id FROM fila_email WHERE status = 'pendente' AND (enviar_apos IS NULL OR enviar_apos <= NOW())";
    $params = [];
    if ($ids !== null) {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) return;
        $sql .= ' AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
        $params = $ids;
    }
    $st = $db->prepare($sql . ' ORDER BY id LIMIT ' . (int) $lote);
    $st->execute($params);
    $lerLinha = $db->prepare('SELECT * FROM fila_email WHERE id = ?');

    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
        if (!$simular && !reservar_email($db, (int) $id)) continue;
        $lerLinha->execute([$id]);
        $e = $lerLinha->fetch();
        if (!$e) continue;

        $para = $e['para'];
        $cc = $e['cc'];
        $assunto = $e['assunto'];
        $desviado = false;
        $retirados = [];
        if ($modo === 'teste') {
            [$liberados, $retirados] = separar_liberados_teste($db, (string) $para, $cc);
            if (!$liberados) {
                $desviado = true;
                $retirados = [];
                $assunto = '[TESTE → ' . $para . ($cc ? '; cc ' . $cc : '') . '] ' . $assunto;
                $para = EMAIL_TESTE_PARA;
                $cc = null;
            } elseif ($retirados) {
                // Sai para os liberados; quem não está na lista fica de fora (fica no histórico)
                $para = array_shift($liberados);
                $cc = $liberados ? implode(', ', $liberados) : null;
            }
        }
        if ($simular) { $log("simulação: fila #{$e['id']} ({$e['tipo']}) → $para" . ($cc ? " cc $cc" : '') . " · $assunto"); continue; }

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
            $semTeste = $retirados ? 'teste, não enviado a ' . implode(', ', $retirados) : null;
            $db->prepare("UPDATE fila_email SET status = 'enviado', tentativas = ?, postmark_id = ?, erro = NULL, enviado_em = NOW(), para_original = ? WHERE id = ?")
               ->execute([$tentativas, $info, $desviado ? 'teste → ' . EMAIL_TESTE_PARA : ($semTeste ? mb_substr($semTeste, 0, 500) : null), $e['id']]);
            if ($e['chamado_id']) {
                $texto = $desviado ? 'Teste, enviado a ' . EMAIL_TESTE_PARA . ' no lugar de ' . $destino
                    : ($retirados ? 'Enviado para ' . $para . ($cc ? ', ' . $cc : '') . ' (teste: não enviado a ' . implode(', ', $retirados) . ', fora dos liberados)'
                                  : 'Enviado para ' . $destino);
                registrar_historico((int) $e['chamado_id'], 'email', 'fila:' . $e['id'], EMAIL_TIPOS[$e['tipo']] ?? $e['tipo'], null, mb_substr($texto, 0, 255));
            }
            $log("fila #{$e['id']} ({$e['tipo']}) enviado → $para");
        } elseif ($definitivo || $tentativas >= ENVIO_TENTATIVAS_MAX) {
            $db->prepare("UPDATE fila_email SET status = 'erro', tentativas = ?, erro = ? WHERE id = ?")->execute([$tentativas, $info, $e['id']]);
            if ($e['chamado_id']) {
                registrar_historico((int) $e['chamado_id'], 'email', 'fila:' . $e['id'], EMAIL_TIPOS[$e['tipo']] ?? $e['tipo'], null,
                    mb_substr('FALHOU para ' . $destino . ': ' . $info, 0, 255));
            }
            $log("ERRO definitivo fila #{$e['id']}: $info");
        } else {
            $db->prepare('UPDATE fila_email SET tentativas = ?, erro = ?, enviar_apos = NOW() + INTERVAL ? MINUTE WHERE id = ?')
               ->execute([$tentativas, $info, $tentativas * 5, $e['id']]);
            $log("tentativa $tentativas falhou, fila #{$e['id']}: $info");
        }
    }
}

/**
 * Fim da requisição: devolve a resposta ao navegador e só então envia os e-mails que a
 * tela acabou de gravar. Se a gravação foi desfeita (rollback), as linhas não existem e
 * nada sai. Falha aqui não aparece para o usuário: o cron tenta de novo.
 */
function enviar_fila_ao_final(): void
{
    $ids = $GLOBALS['HD_ENVIO_IMEDIATO'] ?? [];
    if (!$ids) return;
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
    ignore_user_abort(true);
    @set_time_limit(120);
    try {
        $db = getDb();
        if ($db->inTransaction()) return; // gravação não concluída: fica para o cron
        processar_fila($db, email_modo(), $ids, false, static function (string $m): void {
            if (stripos($m, 'enviado') === false) error_log('[helpdesk e-mail] ' . $m);
        });
    } catch (Throwable $e) {
        error_log('[helpdesk e-mail] envio imediato: ' . $e->getMessage());
    }
}
