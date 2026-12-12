<?php
/**
 * Inclui ou altera um acesso (POST, equipe): id (vazio = novo), empresa_id, titulo, tipo,
 * endereco, usuario, senha (vazia mantém a atual), remover_senha (1 apaga), observacoes.
 * O registro guarda QUAIS campos mudaram, nunca os valores.
 */
$PERFIL_API = 'equipe';
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/acessos-comum.php';
exigir_post();

$id = post_int('id');
$titulo = post_texto('titulo', 150);
$tipo = post_opcao('tipo', array_keys(ACESSO_TIPOS)) ?? 'outro';
$endereco = post_texto('endereco', 255);
$login = post_texto('usuario', 150);
$senha = (string) ($_POST['senha'] ?? '');   // sem trim: espaço pode fazer parte da senha
$removerSenha = post_bool('remover_senha');
$obs = post_texto('observacoes', 5000);
if (!$titulo) responder(['erro' => 'Informe o título do acesso (ex.: SQL Server produção).'], 422);
if (mb_strlen($senha) > 500) responder(['erro' => 'Senha longa demais.'], 422);

try {
    $db = getDb();
    $u = usuario();
    $db->beginTransaction();
    if ($id) {
        $a = carregar_acesso($db, $id);
        if (!$a) { $db->rollBack(); responder(['erro' => 'Acesso não encontrado.'], 404); }
        $mudou = [];
        if ($a['titulo'] !== $titulo) $mudou[] = 'título';
        if ($a['tipo'] !== $tipo) $mudou[] = 'tipo';
        if (($a['endereco'] ?? null) !== $endereco) $mudou[] = 'endereço';
        if (($a['usuario'] ?? null) !== $login) $mudou[] = 'usuário';
        $senhaCripto = $a['senha_cripto'];
        if ($removerSenha) { if ($senhaCripto !== null) $mudou[] = 'senha removida'; $senhaCripto = null; }
        elseif ($senha !== '') { $senhaCripto = cifrar($senha); $mudou[] = 'senha'; }
        $obsAntes = decifrar($a['observacoes_cripto']);
        if ($obsAntes !== $obs) $mudou[] = 'observações';
        if (!$mudou) { $db->rollBack(); responder(['sucesso' => true, 'id' => $id]); }
        $db->prepare('UPDATE acessos SET titulo = ?, tipo = ?, endereco = ?, usuario = ?, senha_cripto = ?, observacoes_cripto = ?,
                      atualizado_por = ?, atualizado_em = NOW() WHERE id = ?')
           ->execute([$titulo, $tipo, $endereco, $login, $senhaCripto, cifrar($obs), $u['id'], $id]);
        registrar_acesso_log($db, $id, (int) $a['empresa_id'], 'alterar', $titulo . ': ' . implode(', ', $mudou));
    } else {
        $empresaId = post_int('empresa_id');
        $st = $db->prepare("SELECT 1 FROM empresas WHERE id = ? AND status = 'ativa'");
        $st->execute([$empresaId]);
        if (!$empresaId || !$st->fetchColumn()) { $db->rollBack(); responder(['erro' => 'Empresa inválida.'], 422); }
        $db->prepare('INSERT INTO acessos (empresa_id, titulo, tipo, endereco, usuario, senha_cripto, observacoes_cripto, criado_por)
                      VALUES (?,?,?,?,?,?,?,?)')
           ->execute([$empresaId, $titulo, $tipo, $endereco, $login, $senha !== '' ? cifrar($senha) : null, cifrar($obs), $u['id']]);
        $id = (int) $db->lastInsertId();
        registrar_acesso_log($db, $id, $empresaId, 'incluir', $titulo);
    }
    $db->commit();
    responder(['sucesso' => true, 'id' => $id]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao salvar o acesso');
}
