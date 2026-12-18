<?php
/**
 * E-mails do helpdesk (fase 3). Tudo entra em fila_email, dentro da mesma transação
 * da mudança. O envio pelo Postmark (email-envio.php) acontece no fim da requisição,
 * depois da resposta à tela; o cron-email.php envia os atrasados e repete as falhas.
 * Regras de quando cada e-mail sai: docs/helpdesk.md, seção "E-mail".
 *
 * EMAIL_MODO (config-helpdesk.php):
 *  - 'desligado' (padrão, inclusive sem a constante ou sem token do Postmark):
 *    o e-mail é montado e gravado como "suspenso", só para conferência na tela
 *    E-mails. Nunca é enviado.
 *  - 'teste': envia, mas TODOS os e-mails vão para EMAIL_TESTE_PARA; o assunto
 *    mostra para quem iria. Nenhum cliente recebe nada.
 *  - 'producao': envia para os destinatários reais.
 */
require_once __DIR__ . '/anexos.php';

const EMAIL_TIPOS = [
    'registrado'    => 'Chamado registrado',
    'atribuido'     => 'Consultor responsável',
    'interacao'     => 'Interação',
    'resolvido'     => 'Resolução (Concordo / Não concordo)',
    'fechado_aviso' => 'Aviso de chamado fechado',
    'resposta_cliente' => 'Aviso ao responsável: cliente respondeu',
    'chamado_novo'  => 'Aviso ao administrador: chamado novo',
    'acesso'        => 'Primeiro acesso',
    'senha'         => 'Redefinição de senha',
];
/** Marca no corpo do e-mail que ajuda a separar a resposta do texto citado. */
const EMAIL_MARCA_RESPOSTA = '##- Responda acima desta linha -##';
/** Limite de anexos por e-mail (o Postmark aceita 10 MB por mensagem, com folga para o texto). */
const EMAIL_ANEXOS_MAX_BYTES = 9 * 1024 * 1024;

function email_modo(): string
{
    $m = defined('EMAIL_MODO') ? EMAIL_MODO : 'desligado';
    if (!in_array($m, ['desligado', 'teste', 'producao'], true)) return 'desligado';
    $token = defined('POSTMARK_SERVER_TOKEN') ? (string) POSTMARK_SERVER_TOKEN : '';
    if ($m !== 'desligado' && ($token === '' || strpos($token, 'troque') === 0)) return 'desligado';
    if ($m === 'teste' && (!defined('EMAIL_TESTE_PARA') || !filter_var(EMAIL_TESTE_PARA, FILTER_VALIDATE_EMAIL))) return 'desligado';
    return $m;
}

/** Remetente dos e-mails (config EMAIL_REMETENTE; o padrão vale se a constante faltar no servidor). */
function email_remetente(): string
{
    return defined('EMAIL_REMETENTE') && EMAIL_REMETENTE ? EMAIL_REMETENTE : 'Newsiga Atendimento <atendimento@newsiga.com.br>';
}

function base_url(): string
{
    return rtrim(defined('BASE_URL') ? BASE_URL : 'https://helpdesk.newsiga.com.br', '/');
}

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** Endereço de resposta exclusivo do chamado (chamado-<id>-<token>@domínio), ou null sem domínio configurado. */
function endereco_resposta(array $chamado): ?string
{
    if (!defined('EMAIL_DOMINIO_RESPOSTA') || !EMAIL_DOMINIO_RESPOSTA) return null;
    return 'chamado-' . (int) $chamado['id'] . '-' . $chamado['token_resposta'] . '@' . EMAIL_DOMINIO_RESPOSTA;
}

/** Moldura comum dos e-mails, com estilos em linha (os leitores de e-mail ignoram CSS externo). */
function layout_email(string $titulo, string $conteudo, bool $comMarcaResposta = false): string
{
    $marca = $comMarcaResposta
        ? '<div style="color:#9aa39e;font-size:11px;margin:0 0 14px">' . EMAIL_MARCA_RESPOSTA . '</div>'
        : '';
    return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><title>' . h($titulo) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#F3F4EF;font-family:Arial,Helvetica,sans-serif;color:#1d2b26">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F3F4EF;padding:24px 0"><tr><td align="center">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border:1px solid #D6DBD5;border-radius:8px">'
        . '<tr><td style="background:#0C2A23;padding:16px 24px;border-radius:8px 8px 0 0;font-size:20px;font-weight:bold;color:#ffffff">'
        . 'newsiga<span style="color:#B9F545;font-weight:normal;margin-left:6px">Suporte</span></td></tr>'
        . '<tr><td style="padding:24px;font-size:14px;line-height:1.55">' . $marca . $conteudo . '</td></tr>'
        . '<tr><td style="padding:14px 24px;border-top:1px solid #D6DBD5;font-size:12px;color:#6b756f">'
        . 'Newsiga Soluções em Sistemas · <a href="' . h(base_url()) . '" style="color:#123D32">' . h(preg_replace('#^https?://#', '', base_url())) . '</a>'
        . '</td></tr></table></td></tr></table></body></html>';
}

function botao_email(string $url, string $rotulo, string $cor = '#123D32'): string
{
    return '<a href="' . h($url) . '" style="display:inline-block;background:' . $cor . ';color:#ffffff;text-decoration:none;'
        . 'padding:10px 18px;border-radius:6px;font-weight:bold;margin:4px 8px 4px 0">' . h($rotulo) . '</a>';
}

function link_chamado_cliente(int $id): string
{
    return base_url() . '/cliente-chamado.php?id=' . $id;
}

/** Solicitante (Para) e pessoas em cópia (Cc) ativas do chamado. Para vazio = ninguém a avisar. */
function destinatarios_chamado(PDO $db, array $chamado): array
{
    $st = $db->prepare("SELECT nome, email, status FROM usuarios WHERE id = ?");
    $st->execute([$chamado['solicitante_id']]);
    $sol = $st->fetch();

    $st = $db->prepare("SELECT cc.email FROM chamado_copias cc LEFT JOIN usuarios u ON u.id = cc.usuario_id
                        WHERE cc.chamado_id = ? AND (u.id IS NULL OR u.status = 'ativo') ORDER BY cc.id");
    $st->execute([$chamado['id']]);
    $copias = array_values(array_unique(array_map('strtolower', $st->fetchAll(PDO::FETCH_COLUMN))));

    $para = ($sol && $sol['status'] === 'ativo') ? strtolower($sol['email']) : null;
    if (!$para && $copias) $para = array_shift($copias);
    $copias = array_values(array_filter($copias, function ($e) use ($para) { return $e !== $para; }));
    return ['para' => $para, 'cc' => $copias, 'nome' => $sol['nome'] ?? ''];
}

/**
 * Corpo de uma ação para o e-mail: prints colados viram imagem no texto (cid:),
 * os outros anexos vão anexados até o limite; o que passar fica como aviso
 * para baixar no portal. Devolve [html, anexos (lista de {id, cid}), excedentes (nomes)].
 */
function acao_para_email(PDO $db, int $acaoId): array
{
    $st = $db->prepare('SELECT texto_html FROM chamado_acoes WHERE id = ?');
    $st->execute([$acaoId]);
    $html = (string) $st->fetchColumn();

    $st = $db->prepare('SELECT id, nome_original, mime, tamanho FROM anexos WHERE acao_id = ? ORDER BY id');
    $st->execute([$acaoId]);
    $anexos = [];
    $excedentes = [];
    $total = 0;
    foreach ($st->fetchAll() as $a) {
        $cabe = $total + (int) $a['tamanho'] <= EMAIL_ANEXOS_MAX_BYTES;
        $marca = '[' . h($a['nome_original']) . ']';
        $ehPrint = preg_match('/^print-[\w-]+\.png$/', $a['nome_original']) && strpos($html, $marca) !== false;
        if ($ehPrint && $cabe) {
            $cid = 'print' . $a['id'] . '@helpdesk';
            $html = str_replace($marca, '<br><img src="cid:' . $cid . '" alt="Print" style="max-width:100%;height:auto;border:1px solid #D6DBD5;border-radius:4px"><br>', $html);
            $anexos[] = ['id' => (int) $a['id'], 'cid' => $cid];
            $total += (int) $a['tamanho'];
        } elseif ($cabe) {
            $anexos[] = ['id' => (int) $a['id'], 'cid' => null];
            $total += (int) $a['tamanho'];
        } else {
            $excedentes[] = $a['nome_original'];
            if ($ehPrint) $html = str_replace($marca, '<em>[imagem disponível no portal]</em>', $html);
        }
    }
    return [$html, $anexos, $excedentes];
}

function citar_acao(string $html, array $excedentes, int $chamadoId): string
{
    $out = '<div style="border-left:3px solid #3F8C63;background:#f6f8f5;padding:10px 14px;margin:12px 0">' . $html . '</div>';
    if ($excedentes) {
        $out .= '<p style="font-size:13px;color:#6b756f">Arquivos grandes demais para o e-mail, disponíveis no portal: '
            . h(implode(', ', $excedentes)) . ' · <a href="' . h(link_chamado_cliente($chamadoId)) . '" style="color:#123D32">abrir o chamado</a></p>';
    }
    return $out;
}

/** Grava na fila. Com o envio desligado, fica como "suspenso" (conferência) e já vai ao histórico. */
function enfileirar_email(PDO $db, string $tipo, ?int $chamadoId, ?int $acaoId, string $para, array $cc, string $assunto,
                          string $corpo, ?string $replyTo = null, array $anexos = [], ?string $enviarApos = null): void
{
    $modo = email_modo();
    $db->prepare('INSERT INTO fila_email (chamado_id, acao_id, tipo, para, cc, assunto, corpo_html, reply_to, anexos, enviar_apos, status)
                  VALUES (?,?,?,?,?,?,?,?,?,?,?)')
       ->execute([$chamadoId, $acaoId, $tipo, $para, $cc ? implode(', ', $cc) : null, mb_substr($assunto, 0, 255), $corpo, $replyTo,
                  $anexos ? json_encode($anexos) : null, $enviarApos, $modo === 'desligado' ? 'suspenso' : 'pendente']);
    if ($modo !== 'desligado' && $enviarApos === null) {
        // Sai logo depois da resposta à tela (email-envio.php); os atrasados ficam para o cron
        if (empty($GLOBALS['HD_ENVIO_IMEDIATO'])) {
            $GLOBALS['HD_ENVIO_IMEDIATO'] = [];
            register_shutdown_function(static function (): void {
                require_once __DIR__ . '/email-envio.php';
                enviar_fila_ao_final();
            });
        }
        $GLOBALS['HD_ENVIO_IMEDIATO'][] = (int) $db->lastInsertId();
    }
    if ($modo === 'desligado' && $chamadoId) {
        // valor_anterior = "fila:<id>": liga a linha do histórico ao e-mail (link "Visualizar e-mail" no ticket)
        registrar_historico($chamadoId, 'email', 'fila:' . $db->lastInsertId(), EMAIL_TIPOS[$tipo] ?? $tipo, null,
            mb_substr('Não enviado (envio de e-mail desligado) · para ' . implode(', ', array_merge([$para], $cc)), 0, 255));
    }
}

function assunto_chamado(array $c, string $prefixo): string
{
    return '[#' . (int) $c['id'] . '] ' . $prefixo . ': ' . $c['assunto'];
}

/* ---------------- Eventos ---------------- */

/** 1. Chamado registrado (aberto pelo portal ou pela equipe em nome do cliente). */
function notificar_registrado(PDO $db, int $chamadoId, int $acaoId): void
{
    $c = carregar_chamado($chamadoId);
    $d = destinatarios_chamado($db, $c);
    if (!$d['para']) return;
    [$html, $anexos, $exc] = acao_para_email($db, $acaoId);
    $corpo = '<p>Olá, ' . h($d['nome']) . '.</p>'
        . '<p>Recebemos o seu chamado <strong>#' . $c['id'] . ' · ' . h($c['assunto']) . '</strong>. '
        . 'Em breve ele será encaminhado a um consultor, e você receberá um aviso.</p>'
        . citar_acao($html, $exc, $chamadoId)
        . '<p>Para acrescentar informações, responda a este e-mail ou use o portal.</p>'
        . botao_email(link_chamado_cliente($chamadoId), 'Acompanhar o chamado');
    enfileirar_email($db, 'registrado', $chamadoId, $acaoId, $d['para'], $d['cc'], assunto_chamado($c, 'Chamado registrado'),
        layout_email('Chamado registrado', $corpo, true), endereco_resposta($c), $anexos);
}

/**
 * 2. Consultor responsável. Sai depois de alguns minutos (parâmetro
 * email_atribuicao_minutos): se o responsável for trocado nesse intervalo,
 * o e-mail anterior é cancelado e só o último sai. Sem responsável: só cancela.
 */
function notificar_atribuido(PDO $db, int $chamadoId, ?int $consultorId): void
{
    $db->prepare("UPDATE fila_email SET status = 'cancelado', erro = 'Responsável trocado antes do envio'
                  WHERE chamado_id = ? AND tipo = 'atribuido' AND status = 'pendente'")->execute([$chamadoId]);
    if (!$consultorId) return;
    $c = carregar_chamado($chamadoId);
    $d = destinatarios_chamado($db, $c);
    if (!$d['para']) return;
    $st = $db->prepare('SELECT nome FROM usuarios WHERE id = ?');
    $st->execute([$consultorId]);
    $consultor = (string) $st->fetchColumn();

    $corpo = '<p>Olá, ' . h($d['nome']) . '.</p>'
        . '<p>O seu chamado <strong>#' . $c['id'] . ' · ' . h($c['assunto']) . '</strong> foi encaminhado para '
        . '<strong>' . h($consultor) . '</strong>, que vai conduzir o atendimento.</p>'
        . '<p>Você será avisado por e-mail a cada nova interação.</p>'
        . botao_email(link_chamado_cliente($chamadoId), 'Acompanhar o chamado');
    $minutos = max(0, (int) parametro('email_atribuicao_minutos', '5'));
    enfileirar_email($db, 'atribuido', $chamadoId, null, $d['para'], $d['cc'], '[#' . (int) $c['id'] . '] ' . $c['assunto'] . ' · Consultor: ' . $consultor,
        layout_email('Consultor responsável', $corpo, true), endereco_resposta($c), [], date('Y-m-d H:i:s', time() + $minutos * 60));
}

/** 3. Ação pública da equipe (que não resolve o chamado). */
function notificar_interacao(PDO $db, int $chamadoId, int $acaoId, int $autorId): void
{
    $c = carregar_chamado($chamadoId);
    $d = destinatarios_chamado($db, $c);
    if (!$d['para']) return;
    $st = $db->prepare('SELECT nome FROM usuarios WHERE id = ?');
    $st->execute([$autorId]);
    $autor = (string) $st->fetchColumn();
    [$html, $anexos, $exc] = acao_para_email($db, $acaoId);

    $aguardando = aguarda_cliente($c)
        ? '<p style="background:#fff7dd;border:1px solid #f0d98a;border-radius:6px;padding:10px 14px"><strong>Estamos aguardando o seu retorno.</strong> '
          . 'Responda a este e-mail para continuar o atendimento. Sem retorno em ' . (int) parametro('prazo_aguardando_dias', '5')
          . ' dias, o chamado é encerrado automaticamente.</p>'
        : '';
    $corpo = '<p>Olá, ' . h($d['nome']) . '.</p>'
        . '<p><strong>' . h($autor) . '</strong> respondeu ao chamado <strong>#' . $c['id'] . ' · ' . h($c['assunto']) . '</strong>:</p>'
        . citar_acao($html, $exc, $chamadoId)
        . $aguardando
        . '<p>Para responder, basta responder a este e-mail.</p>'
        . botao_email(link_chamado_cliente($chamadoId), 'Abrir o chamado');
    enfileirar_email($db, 'interacao', $chamadoId, $acaoId, $d['para'], $d['cc'], assunto_chamado($c, 'Nova interação'),
        layout_email('Nova interação', $corpo, true), endereco_resposta($c), $anexos);
}

/** 4. Resolvido pela equipe, com os links Concordo / Não concordo. $acaoId: a ação enviada junto, se houver. */
function notificar_resolvido(PDO $db, int $chamadoId, ?int $acaoId, int $autorId, string $token): void
{
    $c = carregar_chamado($chamadoId);
    $d = destinatarios_chamado($db, $c);
    if (!$d['para']) return;
    $st = $db->prepare('SELECT nome FROM usuarios WHERE id = ?');
    $st->execute([$autorId]);
    $autor = (string) $st->fetchColumn();
    $anexos = [];
    $citacao = '';
    if ($acaoId) {
        [$html, $anexos, $exc] = acao_para_email($db, $acaoId);
        $citacao = citar_acao($html, $exc, $chamadoId);
    }
    $url = base_url() . '/resolucao.php?t=' . urlencode($token);
    $corpo = '<p>Olá, ' . h($d['nome']) . '.</p>'
        . '<p><strong>' . h($autor) . '</strong> marcou o chamado <strong>#' . $c['id'] . ' · ' . h($c['assunto']) . '</strong> como <strong>resolvido</strong>.</p>'
        . $citacao
        . '<p>Você concorda com a resolução?</p>'
        . '<p>' . botao_email($url . '&r=concordo', 'Concordo') . botao_email($url . '&r=nao_concordo', 'Não concordo', '#b3261e') . '</p>'
        . '<p style="font-size:13px;color:#6b756f">Se não concordar, o chamado volta para o consultor. Sem resposta, ele é fechado automaticamente em '
        . (int) parametro('prazo_fechamento_dias', '5') . ' dias. Responder a este e-mail também reabre o chamado.</p>';
    enfileirar_email($db, 'resolvido', $chamadoId, $acaoId, $d['para'], $d['cc'], assunto_chamado($c, 'Chamado resolvido'),
        layout_email('Chamado resolvido', $corpo, true), endereco_resposta($c), $anexos);
}

/** 5. Resposta por e-mail a chamado Fechado ou Cancelado: avisa que é preciso abrir um novo. */
function notificar_fechado(PDO $db, array $c, string $para): void
{
    $corpo = '<p>Olá.</p>'
        . '<p>Recebemos a sua mensagem sobre o chamado <strong>#' . $c['id'] . ' · ' . h($c['assunto']) . '</strong>, mas ele já está '
        . '<strong>' . h(mb_strtolower(STATUS[$c['status']] ?? $c['status'])) . '</strong> e não recebe mais mensagens. '
        . 'A sua resposta <strong>não foi registrada</strong>.</p>'
        . '<p>Se o assunto continua, abra um novo chamado pelo portal e, se quiser, cite o número #' . $c['id'] . '.</p>'
        . botao_email(base_url() . '/cliente-novo.php', 'Abrir um novo chamado');
    enfileirar_email($db, 'fechado_aviso', (int) $c['id'], null, $para, [], assunto_chamado($c, 'Chamado encerrado'),
        layout_email('Chamado encerrado', $corpo));
}

/**
 * 8. Aviso ao responsável quando o cliente responde (portal, e-mail ou "Não concordo"), além do
 * destaque e do som na tela (backlog HD-13, Felipe, 15/12/2026). Sem responsável ativo, vai para os
 * administradores. Sai sem o endereço de resposta do chamado: a equipe responde pelo sistema, com
 * apontamento. Parâmetro email_resposta_cliente = 0 desliga.
 * $evento: 'resposta' ou 'nao_concordo'. $quem: nome de quem respondeu (vazio = solicitante).
 * Uma falha aqui só vai para o log: o aviso nunca impede a resposta do cliente de ser gravada.
 */
function notificar_resposta_cliente(PDO $db, int $chamadoId, ?int $acaoId, string $evento, string $quem = ''): void
{
    try {
        montar_aviso_resposta_cliente($db, $chamadoId, $acaoId, $evento, $quem);
    } catch (Throwable $e) {
        error_log('[helpdesk] aviso ao responsável, chamado ' . $chamadoId . ': ' . $e->getMessage());
    }
}

function montar_aviso_resposta_cliente(PDO $db, int $chamadoId, ?int $acaoId, string $evento, string $quem): void
{
    if (parametro('email_resposta_cliente', '1') !== '1') return;
    $c = carregar_chamado($chamadoId);
    if (!$c) return;

    $para = [];
    if ($c['responsavel_id']) {
        $st = $db->prepare("SELECT email FROM usuarios WHERE id = ? AND status = 'ativo' AND tipo IN ('consultor','admin')");
        $st->execute([$c['responsavel_id']]);
        if ($email = $st->fetchColumn()) $para[] = strtolower($email);
    }
    if (!$para) {
        $para = array_map('strtolower', $db->query("SELECT email FROM usuarios WHERE tipo = 'admin' AND status = 'ativo' ORDER BY id")
                                              ->fetchAll(PDO::FETCH_COLUMN));
    }
    if (!$para) return;

    if ($quem === '') {
        $st = $db->prepare('SELECT nome FROM usuarios WHERE id = ?');
        $st->execute([$c['solicitante_id']]);
        $quem = (string) $st->fetchColumn() ?: 'O cliente';
    }

    $citacao = '';
    if ($acaoId) {
        $st = $db->prepare('SELECT texto_html FROM chamado_acoes WHERE id = ?');
        $st->execute([$acaoId]);
        // Prints e imagens coladas ficam só no chamado: o aviso leva o texto e o link
        $html = preg_replace('/\[(?:print|imagem)-[\w.-]+\]/', '<em>[imagem no chamado]</em>', (string) $st->fetchColumn());
        $st = $db->prepare('SELECT COUNT(*) FROM anexos WHERE acao_id = ? AND nome_original NOT REGEXP ?');
        $st->execute([$acaoId, '^(print|imagem)-']);
        $nAnexos = (int) $st->fetchColumn();
        $citacao = '<div style="border-left:3px solid #3F8C63;background:#f6f8f5;padding:10px 14px;margin:12px 0">' . $html . '</div>'
            . ($nAnexos ? '<p style="font-size:13px;color:#6b756f">' . $nAnexos . ($nAnexos === 1 ? ' anexo' : ' anexos') . ' no chamado.</p>' : '');
    }

    $semResponsavel = !$c['responsavel_id'];
    $acao = $evento === 'nao_concordo'
        ? 'não concordou com a resolução do chamado'
        : 'respondeu ao chamado';
    $corpo = '<p><strong>' . h($quem) . '</strong> ' . $acao . ' <strong>#' . $c['id'] . ' · ' . h($c['assunto']) . '</strong>'
        . ($evento === 'nao_concordo' ? ', que voltou para Em atendimento' : '') . '.</p>'
        . ($semResponsavel ? '<p style="background:#fff7dd;border:1px solid #f0d98a;border-radius:6px;padding:10px 14px">O chamado está <strong>sem responsável</strong>.</p>' : '')
        . $citacao
        . botao_email(base_url() . '/equipe-chamado.php?id=' . (int) $c['id'], 'Abrir o ticket')
        . '<p style="font-size:13px;color:#6b756f">Responda pelo sistema: a resposta por e-mail não entra no chamado.</p>';
    $titulo = $evento === 'nao_concordo' ? 'Cliente não concordou' : 'Cliente respondeu';
    // Assunto sem "[#id]": se o aviso for encaminhado ao endereço de entrada, não é confundido com resposta ao chamado
    enfileirar_email($db, 'resposta_cliente', (int) $c['id'], $acaoId, array_shift($para), $para,
        'Chamado #' . (int) $c['id'] . ' · ' . $titulo . ': ' . $c['assunto'], layout_email($titulo, $corpo));
}

/**
 * 9. Aviso de chamado novo por e-mail, só para os administradores ativos (Felipe, 18/12/2026):
 * e-mail a cada chamado para todos os consultores viraria ruído e passaria a ser ignorado. Os
 * consultores são avisados nas telas (som, aviso, selo e pop-up do Windows).
 * Não vai para quem abriu o chamado em nome do cliente. Sai sem o endereço de resposta do chamado,
 * como o aviso de resposta do cliente. Parâmetro email_chamado_novo = 0 desliga (migração 010).
 * Uma falha aqui só vai para o log: o aviso nunca impede o chamado de ser aberto.
 */
function notificar_chamado_novo_admin(PDO $db, int $chamadoId, int $acaoId, int $autorId): void
{
    try {
        montar_aviso_chamado_novo($db, $chamadoId, $acaoId, $autorId);
    } catch (Throwable $e) {
        error_log('[helpdesk] aviso de chamado novo ao administrador, chamado ' . $chamadoId . ': ' . $e->getMessage());
    }
}

function montar_aviso_chamado_novo(PDO $db, int $chamadoId, int $acaoId, int $autorId): void
{
    if (parametro('email_chamado_novo', '1') !== '1') return;
    $st = $db->prepare("SELECT c.id, c.assunto, e.nome AS empresa, u.nome AS solicitante, s.nome AS servico, ca.nome AS categoria
                        FROM chamados c JOIN empresas e ON e.id = c.empresa_id JOIN usuarios u ON u.id = c.solicitante_id
                        LEFT JOIN servicos s ON s.id = c.servico_id LEFT JOIN categorias ca ON ca.id = c.categoria_id
                        WHERE c.id = ?");
    $st->execute([$chamadoId]);
    $c = $st->fetch();
    if (!$c) return;

    $st = $db->prepare("SELECT LOWER(email) FROM usuarios WHERE tipo = 'admin' AND status = 'ativo' AND id <> ? ORDER BY id");
    $st->execute([$autorId]);
    $para = array_values(array_unique($st->fetchAll(PDO::FETCH_COLUMN)));
    if (!$para) return;

    $st = $db->prepare('SELECT texto_html FROM chamado_acoes WHERE id = ?');
    $st->execute([$acaoId]);
    // Prints e imagens coladas ficam só no chamado: o aviso leva o texto e o link
    $html = preg_replace('/\[(?:print|imagem)-[\w.-]+\]/', '<em>[imagem no chamado]</em>', (string) $st->fetchColumn());
    $st = $db->prepare('SELECT COUNT(*) FROM anexos WHERE acao_id = ? AND nome_original NOT REGEXP ?');
    $st->execute([$acaoId, '^(print|imagem)-']);
    $nAnexos = (int) $st->fetchColumn();

    $classif = implode(' › ', array_filter([$c['servico'], $c['categoria']]));
    $corpo = '<p><strong>' . h($c['solicitante']) . '</strong> (' . h($c['empresa']) . ') abriu o chamado '
        . '<strong>#' . (int) $c['id'] . ' · ' . h($c['assunto']) . '</strong>' . ($classif ? ', em ' . h($classif) : '') . '.</p>'
        . '<p style="background:#fff7dd;border:1px solid #f0d98a;border-radius:6px;padding:10px 14px">O chamado está <strong>sem responsável</strong>: '
        . 'quem for atender, classifique e assuma no sistema.</p>'
        . '<div style="border-left:3px solid #3F8C63;background:#f6f8f5;padding:10px 14px;margin:12px 0">' . $html . '</div>'
        . ($nAnexos ? '<p style="font-size:13px;color:#6b756f">' . $nAnexos . ($nAnexos === 1 ? ' anexo' : ' anexos') . ' no chamado.</p>' : '')
        . botao_email(base_url() . '/equipe-chamado.php?id=' . (int) $c['id'], 'Abrir o ticket')
        . '<p style="font-size:13px;color:#6b756f">Responda pelo sistema: a resposta por e-mail não entra no chamado.</p>';
    // Assunto sem "[#id]": se o aviso for encaminhado ao endereço de entrada, não é confundido com resposta ao chamado
    enfileirar_email($db, 'chamado_novo', (int) $c['id'], $acaoId, array_shift($para), $para,
        'Chamado #' . (int) $c['id'] . ' · Novo chamado: ' . $c['assunto'] . ' (' . $c['empresa'] . ')', layout_email('Novo chamado', $corpo));
}

/** 6 e 7. Link para criar (primeiro acesso) ou redefinir a senha. */
function email_link_senha(PDO $db, array $usuario, string $token, string $tipo): void
{
    $url = base_url() . '/redefinir-senha.php?t=' . urlencode($token);
    if ($tipo === 'acesso' && in_array($usuario['tipo'] ?? '', ['consultor', 'admin'], true)) {
        // Boas-vindas da equipe (13/12/2026): o onboarding dos clientes não faz sentido para consultor
        $titulo = 'Seu acesso ao Helpdesk da Newsiga';
        $site = preg_replace('#^https?://#', '', base_url());
        $li = fn(string $t) => '<li style="margin:0 0 6px">' . $t . '</li>';
        $h3 = fn(string $t) => '<h3 style="font-size:16px;margin:22px 0 8px;color:#0C2A23">' . $t . '</h3>';
        $corpo = '<p>Olá, ' . h($usuario['nome']) . '. Boas-vindas à equipe de atendimento!</p>'
            . '<p>Criamos o seu acesso ao <strong>Helpdesk da Newsiga</strong>, onde você atende os chamados dos clientes e aponta as suas horas.</p>'
            . $h3('Dados de acesso')
            . '<p style="margin:0 0 4px"><strong>Endereço:</strong> <a href="' . h(base_url()) . '">' . h($site) . '</a></p>'
            . '<p style="margin:0 0 12px"><strong>Login:</strong> ' . h($usuario['email']) . '</p>'
            . '<p>' . botao_email($url, 'Criar minha senha') . '</p>'
            . '<p style="font-size:13px;color:#6b756f">O link vale por 72 horas e só pode ser usado uma vez. '
            . 'Se passar do prazo, use "Esqueci a senha" na tela de entrada.</p>'
            . $h3('No dia a dia')
            . '<ul style="padding-left:20px;margin:0">'
            . $li('<strong>Painel:</strong> os seus chamados pendentes, do mais novo para o mais antigo. Chamado aberto há 15 dias ou mais fica destacado.')
            . $li('<strong>Tickets:</strong> a lista completa, com filtros. Deixe o helpdesk aberto: quando um cliente responde, toca um aviso sonoro e o ticket fica destacado até você abri-lo.')
            . $li('<strong>Toda ação tem apontamento de horas</strong> (data, início, fim e tipo de hora). Ação pública vai por e-mail ao cliente; a interna, só a equipe vê.')
            . $li('<strong>Você decide o status</strong> ao enviar a ação: Em atendimento, Aguardando retorno do cliente ou Resolvido. Responder não muda o status sozinho.')
            . $li('<strong>Responda sempre pelo sistema.</strong> Resposta de consultor por e-mail não entra no chamado (fica sem apontamento) e vai para revisão.')
            . $li('<strong>Horas:</strong> acompanhe as suas horas do mês, com planilha para baixar.')
            . $li('<strong>Acessos dos clientes:</strong> ficam no menu <strong>Acessos</strong>. '
                . 'Se preferir, abra direto pelo ticket, no link de acessos do card <strong>Solicitante</strong>.')
            . '</ul>'
            . $h3('Prazos automáticos')
            . '<ul style="padding-left:20px;margin:0">'
            . $li('Aguardando retorno do cliente sem resposta em ' . (int) parametro('prazo_aguardando_dias', '5') . ' dias corridos: vira Resolvido.')
            . $li('Resolvido sem interação em ' . (int) parametro('prazo_fechamento_dias', '5') . ' dias corridos: vira Fechado e não aceita mais respostas.')
            . $li('Se o cliente responder um chamado Aguardando ou Resolvido, ele volta para Em atendimento (e você é avisado).')
            . '</ul>'
            . '<p>O que o cliente vê está em ' . '<a href="' . h(base_url() . '/como-usar.php') . '">Como usar o portal</a>: vale conhecer para orientar quem tiver dúvida.</p>'
            . '<p>Qualquer dúvida, fale com o Felipe.</p>';
    } elseif ($tipo === 'acesso') {
        // Onboarding (13/12/2026), no lugar do e-mail manual do Movidesk com o POP em PDF:
        // o passo a passo completo fica na página "Como usar" (como-usar.php).
        $titulo = 'Seu acesso ao Portal de Suporte da Newsiga';
        $site = preg_replace('#^https?://#', '', base_url());
        $prazoAg = (int) parametro('prazo_aguardando_dias', '5');
        $prazoFe = (int) parametro('prazo_fechamento_dias', '5');
        $li = fn(string $t) => '<li style="margin:0 0 6px">' . $t . '</li>';
        $h3 = fn(string $t) => '<h3 style="font-size:16px;margin:22px 0 8px;color:#0C2A23">' . $t . '</h3>';
        $corpo = '<p>Olá, ' . h($usuario['nome']) . '. Tudo bem?</p>'
            . '<p>A partir de <strong>1º de janeiro de 2027</strong>, o atendimento da Newsiga passa a ser feito pelo nosso novo '
            . '<strong>Portal de Suporte</strong>, que substitui o Movidesk. Criamos o seu acesso: é o canal oficial para registro e '
            . 'acompanhamento dos seus atendimentos relacionados ao Protheus.</p>'
            . '<p>Os chamados que estavam em andamento no Movidesk já estão no portal, com o mesmo número e todo o histórico. '
            . 'Você também pode continuar respondendo os e-mails dos chamados normalmente.</p>'
            . $h3('Dados de acesso')
            . '<p style="margin:0 0 4px"><strong>Endereço:</strong> <a href="' . h(base_url()) . '">' . h($site) . '</a></p>'
            . '<p style="margin:0 0 12px"><strong>Login:</strong> ' . h($usuario['email']) . '</p>'
            . '<p>' . botao_email($url, 'Criar minha senha') . '</p>'
            . '<p style="font-size:13px;color:#6b756f">O link vale por 72 horas e só pode ser usado uma vez. '
            . 'Se passar do prazo, use "Esqueci a senha" na tela de entrada.</p>'
            . $h3('Como abrir um chamado')
            . '<ol style="padding-left:20px;margin:0">'
            . $li('Entre no portal e clique em <strong>Novo chamado</strong>.')
            . $li('Escolha o <strong>Serviço</strong> e a <strong>Categoria</strong> do assunto.')
            . $li('Escreva um <strong>Assunto</strong> curto e descreva o problema em <strong>Mensagem</strong>. Prints podem ser colados direto no texto (Ctrl+V).')
            . $li('Se precisar, inclua anexos e, em <strong>Em cópia</strong>, quem também acompanha.')
            . $li('Clique em <strong>Enviar chamado</strong>.')
            . '</ol>'
            . '<p>Quanto mais detalhes, mais rápido identificamos e resolvemos. Um assunto por chamado.</p>'
            . $h3('Como funcionam os status')
            . '<ul style="padding-left:20px;margin:0">'
            . $li('Quando o consultor responde e fica <strong>Aguardando o seu retorno</strong>, o chamado passa para <strong>Resolvido</strong> se não houver resposta em ' . $prazoAg . ' dias corridos.')
            . $li('Em <strong>Resolvido</strong>, se você responder (pelo portal ou pelo e-mail), o chamado volta para <strong>Em atendimento</strong>.')
            . $li('Sem interação em ' . $prazoFe . ' dias corridos, o chamado resolvido é <strong>Fechado</strong> e não recebe mais respostas. Para continuar o assunto, abra um novo chamado.')
            . '</ul>'
            . '<p>Você pode responder pelo portal ou respondendo os e-mails do chamado. Chamados novos são abertos só pelo portal.</p>'
            . '<p>' . botao_email(base_url() . '/como-usar.php', 'Ver o passo a passo completo', '#3F8C63') . '</p>'
            . $h3('Por que usar o portal')
            . '<ul style="padding-left:20px;margin:0">'
            . $li('organiza e prioriza as demandas;') . $li('mantém o histórico dos atendimentos;')
            . $li('dá mais agilidade ao suporte;') . $li('evita que solicitações se percam no WhatsApp ou no e-mail.')
            . '</ul>'
            . '<p>Em caso de dúvida no acesso ou na abertura do chamado, é só nos acionar.</p>';
    } else {
        $titulo = 'Redefinição de senha';
        $corpo = '<p>Olá, ' . h($usuario['nome']) . '.</p>'
            . '<p>Recebemos um pedido para redefinir a sua senha do portal de suporte.</p>'
            . '<p>' . botao_email($url, 'Criar uma nova senha') . '</p>'
            . '<p style="font-size:13px;color:#6b756f">O link vale por 1 hora e só pode ser usado uma vez. '
            . 'Se não foi você que pediu, ignore este e-mail: sua senha continua a mesma.</p>';
    }
    enfileirar_email($db, $tipo, null, null, strtolower($usuario['email']), [], $titulo, layout_email($titulo, $corpo));
}
