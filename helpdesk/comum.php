<?php
/**
 * Regras de negócio comuns: rótulos, permissão de ver chamado, histórico
 * e transições de status. A tabela de transições está em docs/helpdesk.md.
 */

const STATUS = [
    'novo'           => 'Novo',
    'em_atendimento' => 'Em atendimento',
    'aguardando'     => 'Aguardando',
    'resolvido'      => 'Resolvido',
    'fechado'        => 'Fechado',
    'cancelado'      => 'Cancelado',
];
const STATUS_PENDENTES = ['novo', 'em_atendimento', 'aguardando'];
const JUSTIFICATIVAS = ['retorno_cliente' => 'Retorno do cliente', 'chamado_totvs' => 'Chamado TOTVS'];
const URGENCIAS = ['baixa' => 'Baixa', 'media' => 'Média', 'alta' => 'Alta', 'urgente' => 'Urgente'];
/** Aguardando o cliente (justificativa vazia conta como retorno do cliente, por causa dos chamados antigos). */
const SQL_AGUARDA_CLIENTE = "status = 'aguardando' AND (justificativa IS NULL OR justificativa = 'retorno_cliente')";
function aguarda_cliente(array $c): bool
{
    return $c['status'] === 'aguardando' && in_array($c['justificativa'] ?? null, [null, 'retorno_cliente'], true);
}

/** Texto digitado vira HTML seguro (sem tags do usuário). */
function texto_para_html(string $texto): string
{
    // Blocos de código entre linhas com ``` (botão "Código" das telas, 17/12/2026): fonte de largura fixa,
    // espaços preservados e estilo em linha, para sair igual no e-mail. Bloco sem fechamento vai até o fim.
    $partes = [];
    $codigo = null;
    $texto_ = [];
    foreach (preg_split('/\r\n|\r|\n/', $texto) as $linha) {
        if (preg_match('/^\s*```/', $linha)) {
            if ($codigo === null) {
                if ($texto_) $partes[] = nl2br(htmlspecialchars(implode("\n", $texto_), ENT_QUOTES, 'UTF-8'), false);
                $texto_ = [];
                $codigo = [];
            } else {
                $partes[] = bloco_codigo_html(implode("\n", $codigo));
                $codigo = null;
            }
            continue;
        }
        if ($codigo !== null) $codigo[] = $linha; else $texto_[] = $linha;
    }
    if ($codigo !== null) $partes[] = bloco_codigo_html(implode("\n", $codigo));
    if ($texto_) $partes[] = nl2br(htmlspecialchars(implode("\n", $texto_), ENT_QUOTES, 'UTF-8'), false);
    return implode('', $partes);
}

function bloco_codigo_html(string $codigo): string
{
    return '<pre class="codigo" style="background:#F4F6F2;border:1px solid #D6DBD5;border-radius:6px;padding:10px 12px;margin:8px 0;'
        . 'font-family:Consolas,Menlo,monospace;font-size:13px;line-height:1.45;white-space:pre-wrap;word-break:break-word">'
        . htmlspecialchars(trim($codigo, "\n"), ENT_QUOTES, 'UTF-8') . '</pre>';
}

/**
 * Assinatura da equipe (copiada do e-mail) limpa para gravar e exibir: mantém tabelas, textos,
 * cores, fontes, espaçamentos, links e imagens https; tira scripts, eventos e estilos perigosos.
 * Assinatura antiga só em texto vira HTML com as quebras de linha (Felipe, 16/12/2026).
 */
function assinatura_html(?string $bruto): string
{
    $bruto = trim((string) $bruto);
    if ($bruto === '') return '';
    if (!preg_match('/<[a-z][^>]*>/i', $bruto)) return texto_para_html($bruto);
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8"><div id="ass">' . $bruto . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    $raiz = $doc->getElementById('ass');
    if (!$raiz) return '';
    $tags = ['table','thead','tbody','tfoot','tr','td','th','p','div','span','br','b','strong','i','em','u','a','img','font','small','hr','ul','ol','li','h1','h2','h3','h4','sub','sup','center'];
    $descartar = ['script','style','head','title','meta','link','iframe','object','embed','form','input','button','select','textarea','svg','noscript','video','audio','base'];
    $atributos = ['style','width','height','align','valign','bgcolor','border','cellpadding','cellspacing','colspan','rowspan','color','face','size','alt','title'];
    $propriedades = '/^(color|background|background-color|font|font-family|font-size|font-weight|font-style|font-variant|text-align|text-decoration|text-transform|line-height|letter-spacing|white-space|vertical-align|width|min-width|max-width|height|min-height|max-height|padding(-top|-right|-bottom|-left)?|margin(-top|-right|-bottom|-left)?|border(-top|-right|-bottom|-left)?(-color|-style|-width)?|border-radius|border-collapse|border-spacing|display|table-layout|mso-[a-z-]+)$/';
    $limparEstilo = function (string $css) use ($propriedades): string {
        $ok = [];
        foreach (explode(';', $css) as $decl) {
            if (!str_contains($decl, ':')) continue;
            [$p, $v] = array_map('trim', explode(':', $decl, 2));
            $p = strtolower($p);
            if (!preg_match($propriedades, $p) || preg_match('/url\s*\(|expression|javascript:|@import|behavior|[<>]/i', $v)) continue;
            $ok[] = "$p: $v";
        }
        return implode('; ', $ok);
    };
    $limpar = function (DOMNode $no) use (&$limpar, $doc, $tags, $descartar, $atributos, $limparEstilo) {
        foreach (iterator_to_array($no->childNodes) as $f) {
            if ($f instanceof DOMComment) { $no->removeChild($f); continue; }
            if (!($f instanceof DOMElement)) continue;
            $tag = strtolower($f->nodeName);
            if (in_array($tag, $descartar, true)) { $no->removeChild($f); continue; }
            $limpar($f);
            if (!in_array($tag, $tags, true)) {
                $frag = $doc->createDocumentFragment();
                while ($f->firstChild) $frag->appendChild($f->firstChild);
                $no->replaceChild($frag, $f);
                continue;
            }
            $href = trim($f->getAttribute('href'));
            $src = trim($f->getAttribute('src'));
            foreach (iterator_to_array($f->attributes) as $at) {
                $nome = strtolower($at->nodeName);
                if (!in_array($nome, $atributos, true)) { $f->removeAttribute($at->nodeName); continue; }
                if ($nome === 'style') {
                    $css = $limparEstilo($at->nodeValue);
                    if ($css === '') $f->removeAttribute($at->nodeName); else $f->setAttribute('style', $css);
                } elseif (preg_match('/[<>]|javascript:|expression/i', $at->nodeValue)) {
                    $f->removeAttribute($at->nodeName);
                }
            }
            if ($tag === 'a' && preg_match('#^(https?://|mailto:|tel:)#i', $href)) {
                $f->setAttribute('href', $href);
                $f->setAttribute('target', '_blank');
                $f->setAttribute('rel', 'noopener noreferrer');
            }
            if ($tag === 'img') {
                if (!preg_match('#^https://#i', $src)) { $no->removeChild($f); continue; }
                $f->setAttribute('src', $src);
            }
        }
    };
    $limpar($raiz);
    $out = '';
    foreach ($raiz->childNodes as $f) $out .= $doc->saveHTML($f);
    return mb_substr(trim($out), 0, 20000);
}


/** Código aleatório do endereço de resposta por e-mail. */
function novo_token_resposta(): string
{
    return bin2hex(random_bytes(5));
}

/** Carrega o chamado (ou null). */
function carregar_chamado(int $id): ?array
{
    $st = getDb()->prepare('SELECT * FROM chamados WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/**
 * Pode ver o chamado? Equipe vê todos. Cliente vê os da própria empresa
 * quando é o solicitante, está em cópia ou tem ve_chamados_empresa.
 */
function pode_ver_chamado(array $chamado): bool
{
    $u = usuario();
    if (!$u) return false;
    if (eh_equipe()) return true;
    if ((int) $chamado['empresa_id'] !== (int) $u['empresa_id']) return false;
    if ($u['ve_chamados_empresa'] || (int) $chamado['solicitante_id'] === (int) $u['id']) return true;

    $st = getDb()->prepare('SELECT 1 FROM chamado_copias WHERE chamado_id = ? AND (usuario_id = ? OR email = ?)');
    $st->execute([$chamado['id'], $u['id'], $u['email']]);
    return (bool) $st->fetchColumn();
}

/** Grava uma linha do histórico (botão Detalhes). $autorId nulo = sistema. */
function registrar_historico(int $chamadoId, string $campo, ?string $anterior, ?string $novo, ?int $autorId, ?string $motivo = null): void
{
    getDb()->prepare('INSERT INTO chamado_historico (chamado_id, campo, valor_anterior, valor_novo, autor_id, motivo) VALUES (?,?,?,?,?,?)')
        ->execute([$chamadoId, $campo, $anterior, $novo, $autorId, $motivo]);
}

/** Rótulo do status com a justificativa, como no Movidesk: "Aguardando » Retorno do cliente". */
function rotulo_status(string $status, ?string $justificativa): string
{
    $r = STATUS[$status] ?? $status;
    if ($justificativa && isset(JUSTIFICATIVAS[$justificativa])) $r .= ' » ' . JUSTIFICATIVAS[$justificativa];
    return $r;
}

/**
 * Muda o status, preenche as datas de controle e grava o histórico.
 * Não faz nada se o status e a justificativa já forem os mesmos.
 */
function mudar_status(array $chamado, string $novo, ?string $justificativa, ?int $autorId, ?string $motivo = null): void
{
    if ($chamado['status'] === $novo && ($chamado['justificativa'] ?? null) === $justificativa) return;

    $campos = ['status = ?', 'justificativa = ?'];
    $valores = [$novo, $justificativa];

    $campos[] = 'aguardando_desde = ?';
    $valores[] = $novo === 'aguardando' ? date('Y-m-d H:i:s') : null;

    if ($novo === 'resolvido') { $campos[] = 'resolvido_em = NOW()'; }
    if ($novo === 'fechado')   { $campos[] = 'fechado_em = NOW()'; }
    if (in_array($novo, STATUS_PENDENTES, true)) { $campos[] = 'resolvido_em = NULL'; $campos[] = 'fechado_em = NULL'; }

    $valores[] = $chamado['id'];
    getDb()->prepare('UPDATE chamados SET ' . implode(', ', $campos) . ' WHERE id = ?')->execute($valores);

    registrar_historico(
        (int) $chamado['id'], 'status',
        rotulo_status($chamado['status'], $chamado['justificativa'] ?? null),
        rotulo_status($novo, $justificativa),
        $autorId, $motivo
    );
}

/**
 * Status que a equipe pode escolher: chave da tela => [status, justificativa].
 * "Aguardando » Chamado TOTVS" criado em 12/12/2026 (Felipe): espera a TOTVS,
 * não resolve sozinho pelo prazo e a resposta do cliente não muda o status.
 */
const STATUS_EQUIPE = [
    'novo'             => ['novo', null],
    'em_atendimento'   => ['em_atendimento', null],
    'aguardando'       => ['aguardando', 'retorno_cliente'],
    'aguardando_totvs' => ['aguardando', 'chamado_totvs'],
    'resolvido'        => ['resolvido', null],
    'cancelado'        => ['cancelado', null],
];

/** Chave de STATUS_EQUIPE que corresponde ao status atual do chamado. */
function chave_status(array $c): string
{
    if ($c['status'] === 'aguardando') return ($c['justificativa'] ?? null) === 'chamado_totvs' ? 'aguardando_totvs' : 'aguardando';
    return $c['status'];
}

/**
 * Status escolhido pelo consultor. Resolvido abre o registro do
 * Concordo / Não concordo e devolve o token dos links do e-mail (só o hash fica no banco).
 */
function aplicar_status_equipe(array $chamado, string $status, int $autorId): ?string
{
    if (!array_key_exists($status, STATUS_EQUIPE)) return null;
    $antes = $chamado['status'];
    [$novo, $justificativa] = STATUS_EQUIPE[$status];
    mudar_status($chamado, $novo, $justificativa, $autorId);
    if ($novo === 'resolvido' && $antes !== 'resolvido') {
        $token = bin2hex(random_bytes(24));
        getDb()->prepare('INSERT INTO aprovacoes_resolucao (chamado_id, token_hash) VALUES (?, ?)')
            ->execute([$chamado['id'], hash('sha256', $token)]);
        return $token;
    }
    return null;
}

/**
 * Campos que a equipe precisa preencher antes de agir no chamado (decisão do Felipe, 12/12/2026).
 * Equipe saiu da classificação em 12/12/2026: cada consultor da Newsiga atende várias áreas,
 * e a equipe só repetia o serviço. A coluna chamados.equipe_id fica no banco, sem uso.
 */
const CAMPOS_CLASSIFICACAO = [
    'servico_id'     => 'Serviço',
    'categoria_id'   => 'Categoria',
    'urgencia'       => 'Urgência',
    'responsavel_id' => 'Responsável',
];

/** Nomes dos campos de classificação ainda vazios. */
function falta_classificar(array $chamado): array
{
    $falta = [];
    foreach (CAMPOS_CLASSIFICACAO as $campo => $nome) {
        if (empty($chamado[$campo])) $falta[] = $nome;
    }
    return $falta;
}

/**
 * A equipe só registra ação, apontamento ou mudança de status (exceto cancelar)
 * em chamado classificado. Responde 422 com os campos que faltam.
 */
function exigir_classificado(array $chamado): void
{
    $falta = falta_classificar($chamado);
    if (!$falta) return;
    $db = getDb();
    if ($db->inTransaction()) $db->rollBack();
    responder(['erro' => 'Classifique o ticket antes de registrar ações. Falta preencher: ' . implode(', ', $falta) . '.',
               'falta_classificar' => $falta], 422);
}

/**
 * A equipe só age (ação, apontamento, classificação, status) em chamado Novo,
 * Em atendimento ou Aguardando. Resolvido, Fechado e Cancelado ficam travados
 * (decisão do Felipe, 12/12/2026). A resposta do cliente em Resolvido continua
 * reabrindo o chamado.
 */
function exigir_editavel(array $chamado): void
{
    if (in_array($chamado['status'], STATUS_PENDENTES, true)) return;
    $db = getDb();
    if ($db->inTransaction()) $db->rollBack();
    responder(['erro' => 'Ticket ' . mb_strtolower(STATUS[$chamado['status']] ?? $chamado['status']) . ': não aceita mais ações, apontamentos nem alterações.'], 422);
}

/** Marca a última ação do chamado (ordena listas e painéis). */
function tocar_chamado(int $chamadoId): void
{
    getDb()->prepare('UPDATE chamados SET ultima_acao_em = NOW() WHERE id = ?')->execute([$chamadoId]);
}

/**
 * Cliente respondeu (portal, e-mail ou "Não concordo"): o ticket fica destacado e toca o aviso
 * sonoro da equipe até o responsável abri-lo (chamado-dados.php). Migração 005.
 */
function marcar_cliente_respondeu(int $chamadoId): void
{
    getDb()->prepare('UPDATE chamados SET cliente_respondeu_em = NOW() WHERE id = ?')->execute([$chamadoId]);
}

/**
 * E-mails em cópia digitados (separados por vírgula, ponto e vírgula, espaço ou linha):
 * válidos, minúsculos, sem repetição, no máximo 10. Problemas vão para $erros.
 */
function ler_copias(string $texto, array &$erros): array
{
    $copias = [];
    foreach (preg_split('/[\s,;]+/', $texto, -1, PREG_SPLIT_NO_EMPTY) as $email) {
        $email = strtolower($email);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $erros[] = "E-mail em cópia inválido: $email"; continue; }
        $copias[$email] = true;
    }
    if (count($copias) > 10) $erros[] = 'No máximo 10 pessoas em cópia.';
    return array_keys($copias);
}

/** "Equipe » Consultor" do responsável, para histórico e telas. */
function rotulo_responsavel(?int $equipeId, ?int $responsavelId): string
{
    if (!$responsavelId && !$equipeId) return 'Não informado';
    $db = getDb();
    $partes = [];
    if ($equipeId) {
        $st = $db->prepare('SELECT nome FROM equipes WHERE id = ?');
        $st->execute([$equipeId]);
        $partes[] = $st->fetchColumn() ?: '?';
    }
    if ($responsavelId) {
        $st = $db->prepare('SELECT nome FROM usuarios WHERE id = ?');
        $st->execute([$responsavelId]);
        $partes[] = $st->fetchColumn() ?: '?';
    }
    return implode(' » ', $partes);
}
