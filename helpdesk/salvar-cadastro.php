<?php
/**
 * Inclui ou altera um cadastro simples (POST, admin): tabela, id (vazio = novo), nome, ativo,
 * e conforme a tabela: equipe_id (servicos), crm_cliente_id (empresas), empresa_id (departamentos),
 * ou chave/valor (parametros).
 */
$PERFIL_API = 'admin';
require_once __DIR__ . '/api.php';
exigir_post();

$tabela = post_opcao('tabela', ['equipes', 'servicos', 'categorias', 'tipos_hora', 'empresas', 'departamentos', 'parametros']);
if (!$tabela) responder(['erro' => 'Cadastro inválido.'], 422);

try {
    $db = getDb();

    if ($tabela === 'parametros') {
        $chave = post_texto('chave');
        $valor = post_texto('valor', 255);
        if (!$chave || $valor === null) responder(['erro' => 'Informe o valor.'], 422);
        if (in_array($chave, ['prazo_aguardando_dias', 'prazo_fechamento_dias', 'anexo_max_mb'], true) && (!ctype_digit($valor) || (int) $valor < 1)) {
            responder(['erro' => 'Use um número inteiro maior que zero.'], 422);
        }
        $st = $db->prepare('UPDATE parametros SET valor = ? WHERE chave = ?');
        $st->execute([$valor, $chave]);
        if (!$st->rowCount() && !$db->query('SELECT 1 FROM parametros WHERE chave = ' . $db->quote($chave))->fetchColumn()) {
            responder(['erro' => 'Parâmetro desconhecido.'], 422);
        }
        responder(['sucesso' => true]);
    }

    $id = post_int('id');
    $nome = post_texto('nome', 150);
    if (!$nome) responder(['erro' => 'Informe o nome.'], 422);
    $ativo = post_bool('ativo');

    // Colunas de cada tabela (o nome da coluna de ativo varia)
    $colunas = ['nome' => $nome];
    switch ($tabela) {
        case 'equipes':    $colunas['ativa'] = $ativo; break;
        case 'categorias': $colunas['ativa'] = $ativo; break;
        case 'tipos_hora': $colunas['ativo'] = $ativo; break;
        case 'servicos':   $colunas['ativo'] = $ativo; $colunas['equipe_id'] = post_int('equipe_id'); break;
        case 'empresas':   $colunas['status'] = $ativo ? 'ativa' : 'inativa'; $colunas['crm_cliente_id'] = post_int('crm_cliente_id'); break;
        case 'departamentos':
            $colunas['empresa_id'] = post_int('empresa_id');
            if (!$colunas['empresa_id']) responder(['erro' => 'Escolha a empresa do departamento.'], 422);
            break;
    }

    if ($id) {
        $sets = implode(', ', array_map(fn($c) => "$c = ?", array_keys($colunas)));
        $db->prepare("UPDATE $tabela SET $sets WHERE id = ?")->execute([...array_values($colunas), $id]);
    } else {
        $cols = implode(', ', array_keys($colunas));
        $marcas = implode(', ', array_fill(0, count($colunas), '?'));
        $db->prepare("INSERT INTO $tabela ($cols) VALUES ($marcas)")->execute(array_values($colunas));
        $id = (int) $db->lastInsertId();
    }
    responder(['sucesso' => true, 'id' => $id]);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') responder(['erro' => 'Já existe um cadastro com esse vínculo (ex.: cliente do CRM repetido).'], 422);
    falha($e, 'Falha ao salvar o cadastro');
} catch (Throwable $e) {
    falha($e, 'Falha ao salvar o cadastro');
}
