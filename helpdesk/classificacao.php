<?php
/**
 * Classificação do chamado pela equipe: serviço, categoria, urgência,
 * responsável e (só admin) cobrar do cliente. Usada por
 * atualizar-chamado.php (botão Salvar classificação) e por salvar-acao.php
 * (o Enviar da ação grava a classificação junto, decisão do Felipe, 12/12/2026).
 *
 * Só os campos presentes no POST são considerados. A mudança de classificação
 * NÃO vai para o histórico, para não poluir (Felipe, 12/12/2026); a exceção é
 * "cobrar do cliente", que mexe na fatura.
 * Deve rodar dentro da transação de quem chama. Devolve o chamado atualizado.
 */
function aplicar_classificacao(PDO $db, array $chamado, array $u): array
{
    $sets = [];
    $vals = [];
    $existe = function (string $tabela, int $id) use ($db): bool {
        $st = $db->prepare("SELECT 1 FROM $tabela WHERE id = ?");
        $st->execute([$id]);
        return (bool) $st->fetchColumn();
    };

    foreach (['servico_id' => ['servicos', 'Serviço'], 'categoria_id' => ['categorias', 'Categoria']] as $campo => [$tabela, $nome]) {
        if (!array_key_exists($campo, $_POST)) continue;
        $novo = post_int($campo);
        if ($novo === ($chamado[$campo] !== null ? (int) $chamado[$campo] : null)) continue;
        if ($novo && !$existe($tabela, $novo)) throw new InvalidArgumentException("Valor inválido em $nome.");
        $sets[] = "$campo = ?"; $vals[] = $novo;
    }

    if (array_key_exists('urgencia', $_POST)) {
        $novo = post_opcao('urgencia', array_keys(URGENCIAS));
        if ($novo !== $chamado['urgencia']) { $sets[] = 'urgencia = ?'; $vals[] = $novo; }
    }

    if (array_key_exists('responsavel_id', $_POST)) {
        $novo = post_int('responsavel_id');
        if ($novo) {
            $st = $db->prepare("SELECT 1 FROM usuarios WHERE id = ? AND tipo IN ('consultor','admin') AND status = 'ativo'");
            $st->execute([$novo]);
            if (!$st->fetchColumn()) throw new InvalidArgumentException('Consultor inválido.');
        }
        if ($novo !== ($chamado['responsavel_id'] !== null ? (int) $chamado['responsavel_id'] : null)) {
            $sets[] = 'responsavel_id = ?'; $vals[] = $novo;
            $responsavelMudou = true;
        }
    }

    if (array_key_exists('cobrar_cliente', $_POST)) {
        $novo = post_bool('cobrar_cliente');
        if ($novo !== (int) $chamado['cobrar_cliente']) {
            if (!eh_admin()) throw new InvalidArgumentException('Só o administrador muda a cobrança do chamado.');
            $sets[] = 'cobrar_cliente = ?'; $vals[] = $novo;
            registrar_historico((int) $chamado['id'], 'cobrar_cliente', $chamado['cobrar_cliente'] ? 'Sim' : 'Não', $novo ? 'Sim' : 'Não', (int) $u['id']);
        }
    }

    if ($sets) {
        $vals[] = $chamado['id'];
        $db->prepare('UPDATE chamados SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);
    }
    // E-mail "consultor responsável", com espera: troca rápida cancela o anterior (email.php)
    if (!empty($responsavelMudou)) notificar_atribuido($db, (int) $chamado['id'], post_int('responsavel_id'));
    return carregar_chamado((int) $chamado['id']);
}
