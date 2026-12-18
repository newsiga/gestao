<?php
/**
 * Inclui ou altera um cadastro simples (POST, admin): tabela, id (vazio = novo), nome, ativo,
 * e conforme a tabela: crm_cliente_id (empresas), empresa_id (departamentos),
 * ou chave/valor (parametros).
 */
$PERFIL_API = 'admin';
require_once __DIR__ . '/api.php';
exigir_post();

/**
 * Grade do tipo de hora (HD-05): dia1..dia7 (1 = segunda), hora_inicio, hora_fim e padrao.
 * Sem horário, o tipo não tem grade. O padrão cobre o que nenhuma grade cobre e é um só:
 * marcar um desmarca os outros. Duas grades ativas não podem se sobrepor no mesmo dia.
 */
function grade_tipo_hora(PDO $db, ?int $id, int $ativo): array
{
    $dias = '';
    for ($d = 1; $d <= 7; $d++) if (post_bool("dia$d")) $dias .= $d;
    $ini = post_texto('hora_inicio') ?: null;
    $fim = post_texto('hora_fim') ?: null;
    $padrao = post_bool('padrao');
    $hm = '/^([01]\d|2[0-3]):[0-5]\d$/';
    if ($ini === null && $fim === null) {
        if ($dias !== '') responder(['erro' => 'Informe o horário da grade (início e fim) ou desmarque os dias.'], 422);
        if (!$padrao) $dias = null;
    } else {
        if (!$ini || !$fim || !preg_match($hm, $ini) || !preg_match($hm, $fim)) responder(['erro' => 'Informe o início e o fim da grade no formato 08:00.'], 422);
        if ($fim <= $ini) responder(['erro' => 'O fim da grade precisa ser depois do início, no mesmo dia.'], 422);
        if ($dias === '') responder(['erro' => 'Marque os dias da semana da grade.'], 422);
        if ($padrao) responder(['erro' => 'O tipo padrão cobre o horário fora das grades e não tem grade própria. Tire o horário ou desmarque "Padrão".'], 422);
        if ($ativo) {
            $st = $db->prepare("SELECT nome, dias, TIME_FORMAT(hora_inicio, '%H:%i') ini, TIME_FORMAT(hora_fim, '%H:%i') fim
                                FROM tipos_hora WHERE ativo = 1 AND hora_inicio IS NOT NULL AND id <> ?");
            $st->execute([$id ?? 0]);
            foreach ($st as $o) {
                $comum = array_intersect(str_split($dias), str_split((string) $o['dias']));
                if ($comum && $ini < $o['fim'] && $o['ini'] < $fim) {
                    responder(['erro' => sprintf('A grade se sobrepõe à de "%s" (%s às %s). Ajuste os dias ou o horário.', $o['nome'], $o['ini'], $o['fim'])], 422);
                }
            }
        }
    }
    if ($padrao) $db->prepare('UPDATE tipos_hora SET padrao = 0 WHERE id <> ?')->execute([$id ?? 0]);
    return ['dias' => $padrao ? null : $dias, 'hora_inicio' => $ini, 'hora_fim' => $fim, 'padrao' => $padrao];
}

$tabela = post_opcao('tabela', ['servicos', 'categorias', 'tipos_hora', 'empresas', 'departamentos', 'parametros']);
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
        case 'tipos_hora':
            $colunas['ativo'] = $ativo;
            $colunas += grade_tipo_hora($db, $id, $ativo);
            break;
        case 'servicos':   $colunas['ativo'] = $ativo; break;
        case 'empresas':
            $colunas['status'] = $ativo ? 'ativa' : 'inativa';
            $colunas['crm_cliente_id'] = post_int('crm_cliente_id');
            // Sempre em cópia (migração 012, Armando 18/12/2026): mesma validação dos e-mails em cópia do ticket
            if (isset($_POST['emails_copia'])) {
                $errosCopia = [];
                $lista = ler_copias((string) $_POST['emails_copia'], $errosCopia);
                if ($errosCopia) responder(['erro' => implode(' ', $errosCopia)], 422);
                $colunas['emails_copia'] = $lista ? implode(',', $lista) : null;
            }
            break;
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
