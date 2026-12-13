<?php
/**
 * Um e-mail do chamado, para o "Visualizar e-mail" do histórico (equipe). GET id (fila_email).
 * Só e-mails ligados a chamado (os de senha e acesso não aparecem aqui). Para quem não é
 * administrador, o código dos links Concordo / Não concordo é escondido: só o cliente responde.
 */
$PERFIL_API = 'equipe';
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/email.php';

$st = getDb()->prepare('SELECT id, chamado_id, tipo, para, cc, assunto, corpo_html, reply_to, status, erro, criado_em, enviado_em, para_original
                        FROM fila_email WHERE id = ? AND chamado_id IS NOT NULL');
$st->execute([get_int('id')]);
$e = $st->fetch();
if (!$e) responder(['erro' => 'E-mail não encontrado.'], 404);

if (!eh_admin()) $e['corpo_html'] = preg_replace('/(resolucao\.php\?t=)[a-f0-9]{48}/', '$1…', $e['corpo_html']);
$e['de'] = defined('EMAIL_REMETENTE') ? EMAIL_REMETENTE : '';
$e['tipo_rotulo'] = EMAIL_TIPOS[$e['tipo']] ?? $e['tipo'];
responder(['sucesso' => true, 'email' => $e]);
