<?php
/**
 * Apontamento de horas: base da fatura (CRM) e do pagamento dos consultores.
 * Regras (docs/helpdesk.md, "Apontamento de horas"):
 * - data, início e fim obrigatórios; fim depois do início, no mesmo dia;
 * - data não pode ser futura;
 * - o consultor não pode ter dois apontamentos no mesmo horário, em nenhum chamado;
 * - consultor inclui e exclui os próprios; admin, os de todos;
 * - toda inclusão e exclusão vai para o histórico do chamado.
 */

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
    $tipo = post_int($prefixo . 'tipo_hora_id');

    $d = DateTime::createFromFormat('!Y-m-d', $data);
    if (!$d || $d->format('Y-m-d') !== $data) throw new InvalidArgumentException('Informe a data do apontamento.');
    if ($data > date('Y-m-d')) throw new InvalidArgumentException('A data do apontamento não pode ser futura.');
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $inicio) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $fim)) {
        throw new InvalidArgumentException('Informe a hora de início e de fim do apontamento.');
    }
    $minutos = (int) ((strtotime("$data $fim") - strtotime("$data $inicio")) / 60);
    if ($minutos <= 0) throw new InvalidArgumentException('O fim do apontamento precisa ser depois do início. Se passou da meia-noite, faça dois apontamentos.');
    if (!$tipo) throw new InvalidArgumentException('Escolha o tipo de hora.');

    $st = getDb()->prepare('SELECT nome FROM tipos_hora WHERE id = ? AND ativo = 1');
    $st->execute([$tipo]);
    $nomeTipo = $st->fetchColumn();
    if (!$nomeTipo) throw new InvalidArgumentException('Tipo de hora inválido.');

    return ['data' => $data, 'inicio' => $inicio, 'fim' => $fim, 'minutos' => $minutos, 'tipo_hora_id' => $tipo, 'tipo_nome' => $nomeTipo];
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
 * Deve rodar dentro da transação de quem chama.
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
    $db->prepare('INSERT INTO apontamentos (chamado_id, acao_id, consultor_id, data, inicio, fim, minutos, tipo_hora_id) VALUES (?,?,?,?,?,?,?,?)')
       ->execute([$chamadoId, $acaoId, $consultor['id'], $ap['data'], $ap['inicio'], $ap['fim'], $ap['minutos'], $ap['tipo_hora_id']]);
    $id = (int) $db->lastInsertId();
    registrar_historico($chamadoId, 'apontamento', null, descrever_apontamento($ap, $consultor['nome']), $autorId, 'Apontamento incluído');
    return $id;
}
