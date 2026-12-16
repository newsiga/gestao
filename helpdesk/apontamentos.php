<?php
/**
 * Apontamento de horas: base da fatura (CRM) e do pagamento dos consultores.
 * Regras (docs/helpdesk.md, "Apontamento de horas"):
 * - data, início e fim obrigatórios; fim depois do início, no mesmo dia;
 * - data não pode ser futura;
 * - o consultor não pode ter dois apontamentos no mesmo horário, em nenhum chamado;
 * - consultor inclui e exclui os próprios; admin, os de todos;
 * - toda inclusão e exclusão vai para o histórico do chamado;
 * - o tipo de hora é automático pela grade (HD-05, Felipe, 15/12/2026): o consultor não
 *   escolhe; o apontamento que cruza o limite de uma faixa é dividido, cada parte com o seu tipo.
 */

/** "07:30" ou "07:30:00" -> 450. */
function hm_minutos(string $hm): int
{
    return (int) substr($hm, 0, 2) * 60 + (int) substr($hm, 3, 2);
}

/** 450 -> "07:30". */
function minutos_hm(int $m): string
{
    return sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
}

/**
 * Divide o intervalo pela grade dos tipos de hora ativos (dias 1 = segunda ... 7 = domingo,
 * fim da faixa exclusivo). O que nenhuma grade cobre fica com o tipo padrão (Hora Normal).
 * Devolve as partes em ordem: [inicio, fim, minutos, tipo_hora_id, tipo_nome].
 */
function dividir_por_tipo_hora(string $data, string $inicio, string $fim, ?array $tipos = null): array
{
    $tipos ??= getDb()->query('SELECT id, nome, dias, hora_inicio, hora_fim, padrao FROM tipos_hora WHERE ativo = 1 ORDER BY id')->fetchAll();
    $dia = date('N', strtotime($data));
    $a = hm_minutos($inicio);
    $b = hm_minutos($fim);
    $faixas = [];
    $padrao = null;
    foreach ($tipos as $t) {
        if ((int) $t['padrao'] && !$padrao) $padrao = $t;
        if ($t['hora_inicio'] !== null && $t['hora_fim'] !== null && str_contains((string) $t['dias'], $dia)) {
            $faixas[] = [hm_minutos($t['hora_inicio']), hm_minutos($t['hora_fim']), $t];
        }
    }
    $cortes = [$a, $b];
    foreach ($faixas as [$fi, $ff]) foreach ([$fi, $ff] as $c) if ($c > $a && $c < $b) $cortes[] = $c;
    $cortes = array_values(array_unique($cortes));
    sort($cortes);

    $partes = [];
    for ($i = 0; $i < count($cortes) - 1; $i++) {
        [$x, $y] = [$cortes[$i], $cortes[$i + 1]];
        $tipo = $padrao;
        foreach ($faixas as [$fi, $ff, $t]) if ($fi <= $x && $x < $ff) { $tipo = $t; break; }
        if (!$tipo) {
            throw new InvalidArgumentException(sprintf('Nenhum tipo de hora cobre %s das %s às %s. Peça ao administrador para marcar um tipo padrão em Cadastros › Tipos de hora.',
                date('d/m/Y', strtotime($data)), minutos_hm($x), minutos_hm($y)));
        }
        $ult = count($partes) - 1;
        if ($ult >= 0 && $partes[$ult]['tipo_hora_id'] === (int) $tipo['id']) {
            $partes[$ult]['fim'] = minutos_hm($y);
            $partes[$ult]['minutos'] += $y - $x;
            continue;
        }
        $partes[] = ['inicio' => minutos_hm($x), 'fim' => minutos_hm($y), 'minutos' => $y - $x,
                     'tipo_hora_id' => (int) $tipo['id'], 'tipo_nome' => $tipo['nome']];
    }
    return $partes;
}

/** "90" -> "1h30". */
function formatar_minutos(int $min): string
{
    return intdiv($min, 60) . 'h' . str_pad((string) ($min % 60), 2, '0', STR_PAD_LEFT);
}

/**
 * Lê e valida os campos de um apontamento vindos do POST (com prefixo opcional).
 * Devolve os dados prontos para gravar ou lança InvalidArgumentException com a mensagem ao usuário.
 */
function ler_apontamento(string $prefixo = ''): array
{
    $data = trim((string) ($_POST[$prefixo . 'data'] ?? ''));
    $inicio = trim((string) ($_POST[$prefixo . 'inicio'] ?? ''));
    $fim = trim((string) ($_POST[$prefixo . 'fim'] ?? ''));

    $d = DateTime::createFromFormat('!Y-m-d', $data);
    if (!$d || $d->format('Y-m-d') !== $data) throw new InvalidArgumentException('Informe a data do apontamento.');
    if ($data > date('Y-m-d')) throw new InvalidArgumentException('A data do apontamento não pode ser futura.');
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $inicio) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $fim)) {
        throw new InvalidArgumentException('Informe a hora de início e de fim do apontamento.');
    }
    $minutos = (int) ((strtotime("$data $fim") - strtotime("$data $inicio")) / 60);
    if ($minutos <= 0) throw new InvalidArgumentException('O fim do apontamento precisa ser depois do início. Se passou da meia-noite, faça dois apontamentos.');

    // Tipo de hora automático: uma parte por faixa da grade (HD-05)
    $partes = dividir_por_tipo_hora($data, $inicio, $fim);
    return ['data' => $data, 'inicio' => $inicio, 'fim' => $fim, 'minutos' => $minutos, 'partes' => $partes];
}

/** Texto do apontamento para o histórico: "11/12/2026 09:00–10:30 (1h30, Normal) · Felipe Valença". */
function descrever_apontamento(array $ap, string $consultor): string
{
    $data = date('d/m/Y', strtotime($ap['data']));
    return mb_substr(sprintf('%s %s–%s (%s, %s) · %s', $data, substr($ap['inicio'], 0, 5), substr($ap['fim'], 0, 5),
        formatar_minutos((int) $ap['minutos']), $ap['tipo_nome'], $consultor), 0, 150);
}

/**
 * Grava o apontamento depois de conferir sobreposição com outros do mesmo consultor.
 * Um registro por parte da grade (ler_apontamento), cada um no histórico.
 * Devolve o id do primeiro. Deve rodar dentro da transação de quem chama.
 */
function gravar_apontamento(PDO $db, int $chamadoId, ?int $acaoId, array $consultor, array $ap, int $autorId): int
{
    // Sobreposição: começa antes do fim do outro e termina depois do início dele
    $st = $db->prepare('SELECT chamado_id, inicio, fim FROM apontamentos
                        WHERE consultor_id = ? AND data = ? AND inicio < ? AND fim > ? LIMIT 1 FOR UPDATE');
    $st->execute([$consultor['id'], $ap['data'], $ap['fim'], $ap['inicio']]);
    if ($outro = $st->fetch()) {
        throw new InvalidArgumentException(sprintf('Já existe apontamento de %s das %s às %s no chamado #%d. Ajuste o horário.',
            $consultor['nome'], substr($outro['inicio'], 0, 5), substr($outro['fim'], 0, 5), $outro['chamado_id']));
    }
    $ins = $db->prepare('INSERT INTO apontamentos (chamado_id, acao_id, consultor_id, data, inicio, fim, minutos, tipo_hora_id) VALUES (?,?,?,?,?,?,?,?)');
    $primeiro = 0;
    foreach ($ap['partes'] as $p) {
        $ins->execute([$chamadoId, $acaoId, $consultor['id'], $ap['data'], $p['inicio'], $p['fim'], $p['minutos'], $p['tipo_hora_id']]);
        $primeiro = $primeiro ?: (int) $db->lastInsertId();
        registrar_historico($chamadoId, 'apontamento', null, descrever_apontamento(['data' => $ap['data']] + $p, $consultor['nome']), $autorId, 'Apontamento incluído');
    }
    return $primeiro;
}
