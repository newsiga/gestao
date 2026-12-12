<?php
/**
 * Exclui um cadastro (POST, admin): tabela, id. Só apaga o que não está em uso;
 * se houver chamado, usuário ou serviço ligado, orienta a inativar (ou bloquear).
 */
$PERFIL_API = 'admin';
require_once __DIR__ . '/api.php';
exigir_post();

$tabela = post_opcao('tabela', ['equipes', 'servicos', 'categorias', 'tipos_hora', 'empresas', 'departamentos', 'usuarios']);
$id = post_int('id');
if (!$tabela || !$id) responder(['erro' => 'Cadastro inválido.'], 422);
if ($tabela === 'usuarios' && $id === (int) usuario()['id']) responder(['erro' => 'Você não pode excluir o próprio usuário.'], 422);

try {
    $db = getDb();
    $db->beginTransaction();
    // Vínculos sem chave estrangeira bloqueante que podem sair junto
    if ($tabela === 'usuarios') {
        $db->prepare('DELETE FROM usuario_equipes WHERE usuario_id = ?')->execute([$id]);
        $db->prepare('DELETE FROM senha_tokens WHERE usuario_id = ?')->execute([$id]);
    }
    if ($tabela === 'equipes') {
        $st = $db->prepare('SELECT 1 FROM usuario_equipes WHERE equipe_id = ? LIMIT 1');
        $st->execute([$id]);
        if ($st->fetchColumn()) {
            $db->rollBack();
            responder(['erro' => 'Há consultores nessa equipe. Tire-os da equipe ou marque a equipe como inativa.'], 422);
        }
    }
    $st = $db->prepare("DELETE FROM $tabela WHERE id = ?");
    $st->execute([$id]);
    $db->commit();
    if (!$st->rowCount()) responder(['erro' => 'Cadastro não encontrado.'], 404);
    responder(['sucesso' => true]);
} catch (PDOException $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    if ($e->getCode() === '23000') {
        responder(['erro' => $tabela === 'usuarios'
            ? 'Este usuário já tem chamados ou ações. Em vez de excluir, mude a situação para Bloqueado.'
            : 'Este cadastro está em uso (chamados, usuários ou serviços). Em vez de excluir, desmarque Ativo.'], 422);
    }
    falha($e, 'Falha ao excluir');
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    falha($e, 'Falha ao excluir');
}
