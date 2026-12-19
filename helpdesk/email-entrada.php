<?php
/**
 * Tratamento de um e-mail recebido (resposta do cliente). Usado pelo
 * webhook-email.php (automático) e pela tela E-mails (revisão manual).
 * Regras: docs/helpdesk.md, seção "E-mail" › "Recebimento".
 */
require_once __DIR__ . '/email.php';

/**
 * Depois de tratado, o e-mail guardado perde o conteúdo dos anexos (base64): os arquivos
 * já estão na pasta de anexos, e repetir no banco só deixaria o banco pesado.
 * Os nomes, tipos e tamanhos continuam. E-mail em revisão mantém tudo (é preciso para gravar).
 */
function aliviar_email_guardado(PDO $db, int $emailId): void
{
    $st = $db->prepare('SELECT conteudo_bruto FROM emails_recebidos WHERE id = ?');
    $st->execute([$emailId]);
    $p = json_decode((string) $st->fetchColumn(), true);
    if (!is_array($p) || empty($p['Attachments'])) return;
    foreach ($p['Attachments'] as $i => $a) $p['Attachments'][$i]['Content'] = '';
    $db->prepare('UPDATE emails_recebidos SET conteudo_bruto = ? WHERE id = ?')->execute([json_encode($p, JSON_UNESCAPED_UNICODE), $emailId]);
}

/** Remetente do payload do Postmark, em minúsculas. */
function entrada_remetente(array $p): string
{
    return strtolower(trim((string) ($p['FromFull']['Email'] ?? $p['From'] ?? '')));
}

/** Todos os endereços de destino (Para, Cc, Cco e o original). */
function entrada_destinos(array $p): array
{
    $lista = [];
    if (!empty($p['OriginalRecipient'])) $lista[] = $p['OriginalRecipient'];
    foreach (['ToFull', 'CcFull', 'BccFull'] as $campo) {
        foreach (($p[$campo] ?? []) as $d) if (!empty($d['Email'])) $lista[] = $d['Email'];
    }
    return array_values(array_unique(array_map('strtolower', $lista)));
}

/** Resposta automática (fora do escritório, devolução, aviso de leitura)? */
function entrada_automatica(array $p): bool
{
    $rem = entrada_remetente($p);
    if (preg_match('/^(mailer-daemon|postmaster|no-?reply|noreply|nao-?responda)@/i', $rem)) return true;
    foreach (($p['Headers'] ?? []) as $hd) {
        $nome = strtolower((string) ($hd['Name'] ?? ''));
        $valor = strtolower(trim((string) ($hd['Value'] ?? '')));
        if ($nome === 'auto-submitted' && $valor !== 'no') return true;
        if (in_array($nome, ['x-autoreply', 'x-autorespond'], true)) return true;
        if ($nome === 'precedence' && in_array($valor, ['bulk', 'junk', 'auto_reply', 'list'], true)) return true;
    }
    return (bool) preg_match('/^\s*(resposta autom|automatic reply|auto.?reply|out of office|fora do escrit|ausente|aus[eê]ncia|f[eé]rias|read:|lida:|undeliverable|n[aã]o entregue)/iu',
        (string) ($p['Subject'] ?? ''));
}

/** Corta o texto no primeiro cabeçalho de citação ("Em … escreveu:", "On … wrote:", bloco De:/Enviado: do Outlook). */
function entrada_cortar_citacao(string $t): string
{
    $t = str_replace("\r", '', $t);
    $cortes = [
        // Gmail e Apple Mail: a linha pode vir quebrada em duas (nome <\nendereço> escreveu:)
        '/^[ \t]*Em [^\n]{3,200}(?:\n[^\n]{0,200})?\sescreveu:[ \t]*$/mu',
        '/^[ \t]*On [^\n]{3,200}(?:\n[^\n]{0,200})?\swrote:[ \t]*$/mu',
        // Outlook: "De: …" seguido de "Enviado/Enviada/Sent/Data/Date: …"
        '/^[ \t]*\*?(De|From):\*?\s[^\n]+\n[ \t]*\*?(Enviad[oa]|Sent|Data|Date):\*?\s/mu',
    ];
    foreach ($cortes as $re) {
        if (preg_match($re, $t, $m, PREG_OFFSET_CAPTURE)) $t = substr($t, 0, $m[0][1]);
    }
    return trim($t);
}

/**
 * Desfaz a quebra automática de linha do texto do e-mail (o Gmail quebra perto de 78 colunas).
 * Só junta quando a linha estava no limite E o HTML do mesmo e-mail mostra as duas pontas
 * seguidas na mesma linha; quebra feita pela pessoa, lista e parágrafo ficam como estão.
 */
function entrada_juntar_linhas(string $t, string $html): string
{
    if ($html === '' || strpos($t, "\n") === false) return $t;
    $limpar = static fn (string $s): string => trim(preg_replace('/[\s\x{00A0}]+/u', ' ', str_replace('*', '', $s)) ?? '');
    $h = preg_replace('#<(style|script|head)\b.*?</\1>#is', '', $html) ?? '';
    $h = preg_replace('/\s+/', ' ', $h) ?? '';
    $h = preg_replace('#<br\s*/?>|</?(?:p|div|li|ul|ol|tr|td|table|h[1-6]|blockquote)\b[^>]*>#i', "\n", $h) ?? '';
    $h = html_entity_decode(strip_tags($h), ENT_QUOTES, 'UTF-8');
    $noHtml = "\n" . implode("\n", array_map($limpar, explode("\n", $h))) . "\n";

    $linhas = explode("\n", $t);
    $saida = [array_shift($linhas)];
    $anterior = $saida[0]; // linha original: a largura é a dela, não a da linha já juntada
    foreach ($linhas as $l) {
        $a = $limpar($anterior); $b = $limpar($l);
        $junta = false;
        if ($a !== '' && $b !== '') {
            $pb = explode(' ', $b);
            $largura = mb_strlen(rtrim($anterior)) + 1 + mb_strlen($pb[0]);
            $emenda = implode(' ', array_slice(explode(' ', $a), -4)) . ' ' . implode(' ', array_slice($pb, 0, 4));
            $junta = $largura > 70 && strpos($noHtml, $emenda) !== false;
        }
        if ($junta) $saida[count($saida) - 1] = rtrim($saida[count($saida) - 1]) . ' ' . ltrim($l);
        else $saida[] = $l;
        $anterior = $l;
    }
    return implode("\n", $saida);
}

/** Texto da resposta, sem o histórico citado. */
function entrada_texto(array $p): string
{
    // O Postmark tira o histórico, mas às vezes deixa o cabeçalho da citação
    $t = entrada_cortar_citacao(trim((string) ($p['StrippedTextReply'] ?? '')));
    if ($t === '') {
        $t = (string) ($p['TextBody'] ?? '');
        if ($t === '' && !empty($p['HtmlBody'])) {
            $t = html_entity_decode(strip_tags(preg_replace('#<br\s*/?>|</p>|</div>#i', "\n", $p['HtmlBody'])), ENT_QUOTES, 'UTF-8');
        }
        // Corta na marca do nosso e-mail e nos cabeçalhos de citação mais comuns
        $cortes = ['/' . preg_quote(EMAIL_MARCA_RESPOSTA, '/') . '/u', '/^\s*Em .{5,120} escreveu:\s*$/mu', '/^\s*On .{5,120} wrote:\s*$/mu',
                   '/^-{2,}\s*(Mensagem original|Original Message)\s*-{2,}/mui', '/^\s*(De|From):\s.+$/mu', '/^_{8,}\s*$/mu'];
        foreach ($cortes as $re) {
            if (preg_match($re, $t, $m, PREG_OFFSET_CAPTURE)) $t = substr($t, 0, $m[0][1]);
        }
        $t = trim(preg_replace('/^>.*$/m', '', $t));
    }
    $t = entrada_juntar_linhas(str_replace("\r", '', $t), (string) ($p['HtmlBody'] ?? ''));
    return trim(preg_replace("/\n{3,}/", "\n\n", $t));
}

/** Tipos de imagem que a tela mostra no meio do texto, com a extensão do nome gravado. */
const EXT_IMAGEM_EM_LINHA = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/jpg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'];

/**
 * ContentIDs das imagens que só aparecem dentro do histórico citado do HTML (depois do
 * início da citação do Gmail, Outlook, Apple Mail ou Yahoo). Elas já estão no chamado.
 */
function entrada_imagens_citadas(string $html): array
{
    if ($html === '') return [];
    $inicio = null;
    foreach (['/class="[^"]*gmail_quote/i', '/<blockquote/i', '/id="(divRplyFwdMsg|appendonsend)"/i',
              '/OutlookMessageHeader/i', '/class="[^"]*yahoo_quoted/i'] as $re) {
        if (preg_match($re, $html, $m, PREG_OFFSET_CAPTURE) && ($inicio === null || $m[0][1] < $inicio)) $inicio = $m[0][1];
    }
    if ($inicio === null) return [];
    $antes = $depois = [];
    preg_match_all('/src\s*=\s*["\']?cid:([^"\'\s>]+)/i', $html, $ms, PREG_OFFSET_CAPTURE);
    foreach ($ms[1] as [$id, $pos]) {
        if ($pos < $inicio) $antes[entrada_cid($id)] = true; else $depois[entrada_cid($id)] = true;
    }
    return array_diff_key($depois, $antes);
}

/** ContentID sem o prefixo "cid:" e sem <>, para comparar com a marca do Outlook. */
function entrada_cid(string $id): string
{
    return strtolower(trim(preg_replace('/^cid:/i', '', trim($id)), '<> '));
}

/**
 * Marcas de imagem em linha no texto do e-mail: Gmail escreve "[image: nome]" e o Outlook
 * "[cid:image001.png@01DA...]". Cada uma vira "[imagem-<ação>-N.ext]" (o nome gravado);
 * a do Outlook pelo ContentID, a do Gmail pela ordem. Marca sem imagem gravada (logotipo
 * de assinatura, tipo não aceito) sai do texto.
 */
function entrada_marcas_imagem(string $texto, array $emLinha): string
{
    $livres = array_values($emLinha);
    $usados = [];
    $texto = preg_replace_callback('/\[cid:([^\]\s]+)\]/i', static function (array $m) use ($emLinha, &$usados): string {
        $nome = $emLinha[entrada_cid($m[1])] ?? null;
        if ($nome === null) return '';
        $usados[$nome] = true;
        return '[' . $nome . ']';
    }, $texto);
    $livres = array_values(array_filter($livres, static fn ($n) => !isset($usados[$n])));
    $texto = preg_replace_callback('/\[image: [^\]\r\n]*\]/i', static function () use (&$livres): string {
        $nome = array_shift($livres);
        return $nome === null ? '' : '[' . $nome . ']';
    }, $texto);
    return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+\n/', "\n", $texto)));
}

/** Usuário ativo com o e-mail (ou null). */
function entrada_usuario(PDO $db, string $email): ?array
{
    $st = $db->prepare("SELECT id, tipo, empresa_id, nome, email, ve_chamados_empresa FROM usuarios WHERE email = ? AND status = 'ativo'");
    $st->execute([$email]);
    return $st->fetch() ?: null;
}

/** O remetente pode responder no chamado? Solicitante, pessoa em cópia ou cliente que vê os chamados da empresa. */
function entrada_pode_responder(PDO $db, array $c, string $email, ?array $u): bool
{
    if ($u && $u['tipo'] === 'cliente' && (int) $u['empresa_id'] === (int) $c['empresa_id']
        && ($u['ve_chamados_empresa'] || (int) $u['id'] === (int) $c['solicitante_id'])) return true;
    $st = $db->prepare('SELECT 1 FROM chamado_copias WHERE chamado_id = ? AND LOWER(email) = ?');
    $st->execute([$c['id'], $email]);
    return (bool) $st->fetchColumn();
}

/** Chamado pelo endereço exclusivo (token conferido) ou, na falta, pelo [#número] do assunto. [chamado|null, pelo_endereco] */
function entrada_chamado(array $p): array
{
    foreach (entrada_destinos($p) as $d) {
        if (preg_match('/^chamado-(\d+)-([a-f0-9]{10})@/', $d, $m)) {
            $c = carregar_chamado((int) $m[1]);
            if ($c && hash_equals($c['token_resposta'], $m[2])) return [$c, true];
        }
    }
    if (preg_match('/\[#(\d+)\]/', (string) ($p['Subject'] ?? ''), $m)) {
        $c = carregar_chamado((int) $m[1]);
        if ($c) return [$c, false];
    }
    return [null, false];
}

/**
 * Processa o e-mail $emailId (já gravado em emails_recebidos). Deve rodar dentro de uma transação.
 * $forcarChamado: revisão manual (o administrador escolheu o chamado; pula a conferência do remetente).
 * Devolve [status, motivo, chamado_id, acao_id].
 */
function processar_entrada(PDO $db, array $p, int $emailId, ?int $forcarChamado = null): array
{
    $rem = entrada_remetente($p);
    if (!$forcarChamado && entrada_automatica($p)) return ['descartado', 'Resposta automática', null, null];

    if ($forcarChamado) {
        $c = carregar_chamado($forcarChamado);
        if (!$c) return ['em_revisao', 'Ticket escolhido não existe', null, null];
    } else {
        [$c] = entrada_chamado($p);
        if (!$c) return ['em_revisao', 'Ticket não identificado', null, null];
    }
    $cid = (int) $c['id'];
    $u = entrada_usuario($db, $rem);

    if (!$forcarChamado) {
        if ($u && $u['tipo'] !== 'cliente') return ['em_revisao', 'Resposta de consultor por e-mail (use o sistema, com apontamento)', $cid, null];
        if (!entrada_pode_responder($db, $c, $rem, $u)) return ['em_revisao', 'Remetente sem acesso ao ticket', $cid, null];
    }

    if (in_array($c['status'], ['fechado', 'cancelado'], true)) {
        if ($forcarChamado) return ['em_revisao', 'Ticket encerrado não recebe mensagens', $cid, null];
        if (parametro('avisar_resposta_fechado', '1') === '1') {
            notificar_fechado($db, $c, $rem);
            return ['fechado_avisado', 'Ticket ' . mb_strtolower(STATUS[$c['status']]) . ': remetente avisado', $cid, null];
        }
        return ['descartado', 'Ticket ' . mb_strtolower(STATUS[$c['status']]), $cid, null];
    }

    $texto = entrada_texto($p);
    $arquivos = $p['Attachments'] ?? [];
    if ($texto === '' && !$arquivos) return ['descartado', 'Mensagem vazia', $cid, null];

    $autorId = ($u && $u['tipo'] === 'cliente') ? (int) $u['id'] : null;
    $db->prepare("INSERT INTO chamado_acoes (chamado_id, autor_id, publica, texto_html, origem, email_recebido_id) VALUES (?,?,1,'',?,?)")
       ->execute([$cid, $autorId, 'email', $emailId]);
    $acaoId = (int) $db->lastInsertId();

    // Anexos: imagens pequenas em linha costumam ser logotipo de assinatura e ficam de fora.
    // Imagens em linha que ficam ganham o nome imagem-<ação>-N.<ext>, e a marca delas no texto
    // vira [esse nome], que a tela troca pela imagem (corpoComPrints em helpdesk.js).
    // Imagens do histórico citado (o Gmail do celular reenvia as das mensagens anteriores) ficam de fora.
    $citadas = entrada_imagens_citadas((string) ($p['HtmlBody'] ?? ''));
    $recusados = [];
    $emLinha = []; // ContentID (sem "cid:" e <>) => nome gravado, na ordem do e-mail
    $n = 0;
    foreach ($arquivos as $a) {
        $conteudo = base64_decode((string) ($a['Content'] ?? ''), true);
        if ($conteudo === false || $conteudo === '') continue;
        $inline = !empty($a['ContentID']) && strpos((string) ($a['ContentType'] ?? ''), 'image/') === 0;
        if ($inline && strlen($conteudo) < 15 * 1024) continue;
        if ($inline && isset($citadas[entrada_cid((string) $a['ContentID'])])) continue;
        $nome = (string) ($a['Name'] ?? 'anexo');
        $ext = $inline ? (EXT_IMAGEM_EM_LINHA[strtolower((string) $a['ContentType'])] ?? null) : null;
        if ($ext) $nome = 'imagem-' . $acaoId . '-' . (++$n) . '.' . $ext;
        try {
            gravar_anexo_conteudo($db, $acaoId, $nome, $conteudo, $inline ? 1 : 0);
            if ($ext) $emLinha[entrada_cid((string) $a['ContentID'])] = $nome;
        } catch (InvalidArgumentException $ex) {
            $recusados[] = $ex->getMessage();
        }
    }

    $texto = entrada_marcas_imagem($texto, $emLinha);
    $html = ($autorId ? '' : '<p><em>Resposta por e-mail de ' . h($rem) . '</em></p>') . texto_para_html($texto !== '' ? $texto : '(sem texto, só anexos)');
    $db->prepare('UPDATE chamado_acoes SET texto_html = ? WHERE id = ?')->execute([$html, $acaoId]);
    if ($recusados) {
        $db->prepare('UPDATE chamado_acoes SET texto_html = CONCAT(texto_html, ?) WHERE id = ?')
           ->execute(['<p><em>Anexos não aceitos: ' . h(implode(' ', $recusados)) . '</em></p>', $acaoId]);
    }

    // Mesma regra da resposta pelo portal: reabre Aguardando » Retorno do cliente e Resolvido
    if (aguarda_cliente($c) || $c['status'] === 'resolvido') {
        mudar_status($c, 'em_atendimento', null, $autorId, 'Resposta do cliente por e-mail');
    }
    tocar_chamado($cid);
    // Destaque e aviso sonoro para a equipe (resposta de fora; a de consultor gravada na revisão não conta)
    if (!$u || $u['tipo'] === 'cliente') {
        marcar_cliente_respondeu($cid);
        notificar_resposta_cliente($db, $cid, $acaoId, 'resposta', $u ? (string) $u['nome'] : $rem);
    }
    return ['processado', $forcarChamado ? 'Gravado na revisão' : null, $cid, $acaoId];
}
