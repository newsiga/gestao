<?php
/**
 * Tela E-mails (admin). GET:
 *  - aba = revisao | recebidos | enviados: lista (últimos 200) e contadores;
 *  - fila_id = N: corpo do e-mail da fila, para a prévia;
 *  - recebido_id = N: texto completo e anexos de um e-mail recebido.
 */
$PERFIL_API = 'admin';
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/email.php';

$db = getDb();
try {
    if ($id = get_int('fila_id')) {
        $st = $db->prepare('SELECT id, chamado_id, tipo, para, cc, assunto, corpo_html, reply_to, status, erro FROM fila_email WHERE id = ?');
        $st->execute([$id]);
        $e = $st->fetch();
        if (!$e) responder(['erro' => 'E-mail não encontrado.'], 404);
        responder(['sucesso' => true, 'email' => $e]);
    }
    if ($id = get_int('recebido_id')) {
        $st = $db->prepare('SELECT id, remetente, destinatario, assunto, texto_resposta, conteudo_bruto, chamado_id, status, motivo, recebido_em FROM emails_recebidos WHERE id = ?');
        $st->execute([$id]);
        $e = $st->fetch();
        if (!$e) responder(['erro' => 'E-mail não encontrado.'], 404);
        $p = json_decode($e['conteudo_bruto'], true) ?: [];
        $e['anexos'] = array_map(function ($a) {
            return ['nome' => $a['Name'] ?? 'anexo', 'tipo' => $a['ContentType'] ?? '', 'tamanho' => (int) ($a['ContentLength'] ?? 0)];
        }, $p['Attachments'] ?? []);
        $e['texto_completo'] = (string) ($p['TextBody'] ?? '');
        unset($e['conteudo_bruto']);
        responder(['sucesso' => true, 'email' => $e]);
    }

    $aba = $_GET['aba'] ?? 'revisao';
    if ($aba === 'enviados') {
        $lista = $db->query('SELECT f.id, f.chamado_id, f.tipo, f.para, f.cc, f.assunto, f.status, f.tentativas, f.erro, f.criado_em, f.enviado_em, f.enviar_apos
                             FROM fila_email f ORDER BY f.id DESC LIMIT 200')->fetchAll();
    } else {
        $where = $aba === 'recebidos' ? '1=1' : "status = 'em_revisao'";
        $lista = $db->query("SELECT id, remetente, destinatario, assunto, LEFT(texto_resposta, 300) AS trecho, chamado_id, acao_id, status, motivo, recebido_em
                             FROM emails_recebidos WHERE $where ORDER BY id DESC LIMIT 200")->fetchAll();
    }
    $cont = [
        'revisao'  => (int) $db->query("SELECT COUNT(*) FROM emails_recebidos WHERE status = 'em_revisao'")->fetchColumn(),
        'pendente' => (int) $db->query("SELECT COUNT(*) FROM fila_email WHERE status = 'pendente'")->fetchColumn(),
        'erro'     => (int) $db->query("SELECT COUNT(*) FROM fila_email WHERE status = 'erro'")->fetchColumn(),
    ];
    responder(['sucesso' => true, 'lista' => $lista, 'contadores' => $cont, 'tipos' => EMAIL_TIPOS, 'modo' => email_modo(),
               'teste_para' => email_modo() === 'teste' ? EMAIL_TESTE_PARA : null]);
} catch (Throwable $e) {
    falha($e, 'Falha ao carregar os e-mails');
}
