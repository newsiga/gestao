<?php
/**
 * Links de senha por e-mail: 'senha' (esqueci a senha, vale 1 h) e 'acesso'
 * (primeiro acesso enviado pelo administrador, vale 72 h). Uso único; só o hash
 * fica no banco. Um link novo invalida os anteriores do mesmo usuário.
 */
require_once __DIR__ . '/email.php';

const SENHA_TOKEN_HORAS = ['senha' => 1, 'acesso' => 72];
const SENHA_PEDIDOS_POR_HORA = 3;

/** Cria o link e põe o e-mail na fila. Devolve false se passou do limite de pedidos por hora. */
function criar_link_senha(PDO $db, array $usuario, string $tipo): bool
{
    $st = $db->prepare('SELECT COUNT(*) FROM senha_tokens WHERE usuario_id = ? AND criado_em > NOW() - INTERVAL 1 HOUR');
    $st->execute([$usuario['id']]);
    if ($tipo === 'senha' && (int) $st->fetchColumn() >= SENHA_PEDIDOS_POR_HORA) return false;

    $db->prepare('UPDATE senha_tokens SET usado_em = NOW() WHERE usuario_id = ? AND usado_em IS NULL')->execute([$usuario['id']]);
    $token = bin2hex(random_bytes(24));
    $db->prepare('INSERT INTO senha_tokens (usuario_id, tipo, token_hash, expira_em) VALUES (?,?,?, NOW() + INTERVAL ? HOUR)')
       ->execute([$usuario['id'], $tipo, hash('sha256', $token), SENHA_TOKEN_HORAS[$tipo]]);
    email_link_senha($db, $usuario, $token, $tipo);
    return true;
}

/** Token válido (não usado, não vencido, usuário ativo) ou null. */
function token_senha_valido(PDO $db, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{48}$/', $token)) return null;
    $st = $db->prepare("SELECT t.id AS token_id, t.tipo AS token_tipo, u.id, u.nome, u.email
                        FROM senha_tokens t JOIN usuarios u ON u.id = t.usuario_id
                        WHERE t.token_hash = ? AND t.usado_em IS NULL AND t.expira_em > NOW() AND u.status = 'ativo'");
    $st->execute([hash('sha256', $token)]);
    return $st->fetch() ?: null;
}
