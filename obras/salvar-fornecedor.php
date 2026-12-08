<?php
/** Cria (sem id) ou altera (com id) um fornecedor ou prestador. */
require_once __DIR__ . '/api.php';
exigir_post();

$id = post_int('id');
$nome = post_texto('nome');
$categoria = post_opcao('categoria', ['material', 'mao_de_obra', 'servico', 'documentacao', 'outros']);
$status = post_opcao('status', ['ativo', 'inativo']) ?? 'ativo';

$erros = [];
if ($nome === null) $erros[] = 'Nome é obrigatório.';
if ($categoria === null) $erros[] = 'Categoria inválida.';
if ($erros) responder(['erro' => 'Dados inválidos', 'detalhes' => $erros], 422);

$campos = [$nome, $categoria, post_texto('pix'), post_texto('telefone'), post_texto('observacao'), $status];

try {
    $db = getDb();
    if ($id) {
        $campos[] = $id;
        $db->prepare('UPDATE fornecedores SET nome=?, categoria=?, pix=?, telefone=?, observacao=?, status=? WHERE id=?')->execute($campos);
    } else {
        $db->prepare('INSERT INTO fornecedores (nome, categoria, pix, telefone, observacao, status) VALUES (?,?,?,?,?,?)')->execute($campos);
        $id = (int) $db->lastInsertId();
    }
    responder(['sucesso' => true, 'id' => $id, 'nome' => $nome]);
} catch (Throwable $e) {
    falha($e, 'Falha ao gravar fornecedor');
}
