<?php
/** Dá baixa num lançamento a pagar: data, forma e quem pagou. */
require_once __DIR__ . '/api.php';
exigir_post();

$id = post_int('id');
$data = post_data('data_pagamento') ?? date('Y-m-d');
$pagoPor = post_opcao('pago_por', ['felipe', 'paulinho', 'empresa']);

if (!$id) responder(['erro' => 'Lançamento inválido.'], 422);
if ($pagoPor === null) responder(['erro' => 'Informe quem pagou.'], 422);

try {
    getDb()->prepare("UPDATE lancamentos SET status='pago', data_pagamento=?, forma_pagamento=COALESCE(?, forma_pagamento), pago_por=? WHERE id=?")
        ->execute([$data, post_texto('forma_pagamento'), $pagoPor, $id]);
    responder(['sucesso' => true]);
} catch (Throwable $e) {
    falha($e, 'Falha ao dar baixa');
}
