<?php
/**
 * Helpers das cotações, usados pelos endpoints *-cotacao.php. Só pode ser
 * incluído depois de api.php (usa responder()).
 */

/** Carrega a cotação ou responde 404. */
function carregar_cotacao(PDO $db, ?int $id): array
{
    if (!$id) responder(['erro' => 'Cotação inválida.'], 422);
    $st = $db->prepare('SELECT * FROM cotacoes WHERE id = ?');
    $st->execute([$id]);
    $c = $st->fetch();
    if (!$c) responder(['erro' => 'Cotação não encontrada.'], 404);
    return $c;
}

/** Cotação fechada não muda: para corrigir, reabra antes. */
function exigir_aberta(array $cotacao): void
{
    if ($cotacao['status'] !== 'aberta') {
        responder(['erro' => 'Cotação fechada. Reabra para alterar.'], 422);
    }
}

/** Cotação dona de um item ou de uma loja da cotação. */
function cotacao_de(PDO $db, string $tabela, ?int $id): array
{
    if (!$id || !in_array($tabela, ['cotacao_itens', 'cotacao_lojas'], true)) {
        responder(['erro' => 'Registro inválido.'], 422);
    }
    $st = $db->prepare("SELECT cotacao_id FROM $tabela WHERE id = ?");
    $st->execute([$id]);
    $cotacaoId = $st->fetchColumn();
    if ($cotacaoId === false) responder(['erro' => 'Registro não encontrado.'], 404);
    return carregar_cotacao($db, (int) $cotacaoId);
}

/** JSON do POST como array; inválido vira []. */
function post_json(string $campo): array
{
    $v = json_decode((string) ($_POST[$campo] ?? ''), true);
    return is_array($v) ? $v : [];
}

/** Número de um valor qualquer ("1.234,56", "1234.56", 12); inválido vira null. */
function decimal_de($v): ?float
{
    if ($v === null) return null;
    $v = trim((string) $v);
    if ($v === '') return null;
    if (strpos($v, ',') !== false) $v = str_replace(['.', ','], ['', '.'], $v);
    return is_numeric($v) ? round((float) $v, 2) : null;
}
