<?php
/**
 * Regras de negócio comuns: rótulos, permissão de ver chamado, histórico
 * e transições de status. A tabela de transições está em docs/helpdesk.md.
 */

const STATUS = [
    'novo'           => 'Novo',
    'em_atendimento' => 'Em atendimento',
    'aguardando'     => 'Aguardando',
    'resolvido'      => 'Resolvido',
    'fechado'        => 'Fechado',
    'cancelado'      => 'Cancelado',
];
const STATUS_PENDENTES = ['novo', 'em_atendimento', 'aguardando'];
const JUSTIFICATIVAS = ['retorno_cliente' => 'Retorno do cliente', 'chamado_totvs' => 'Chamado TOTVS'];
const URGENCIAS = ['baixa' => 'Baixa', 'media' => 'Média', 'alta' => 'Alta', 'urgente' => 'Urgente'];
/** Aguardando o cliente (justificativa vazia conta como retorno do cliente, por causa dos chamados antigos). */
const SQL_AGUARDA_CLIENTE = "status = 'aguardando' AND (justificativa IS NULL OR justificativa = 'retorno_cliente')";
function aguarda_cliente(array $c): bool
{
    return $c['status'] === 'aguardando' && in_array($c['justificativa'] ?? null, [null, 'retorno_cliente'], true);
}

/** Texto digitado vira HTML seguro (sem tags do usuário). */
function texto_para_html(string $texto): string
{
    return nl2br(htmlspecialchars($texto, ENT_QUOTES, 'UTF-8'), false);
}

/** Código aleatório do endereço de resposta por e-mail. */
function novo_token_resposta(): string
{
    return bin2hex(random_bytes(5));
}

/** Carrega o chamado (ou null). */
function carregar_chamado(int $id): ?array
{
    $st = getDb()->prepare('SELECT * FROM chamados WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/**
 * Pode ver o chamado? Equipe vê todos. Cliente vê os da própria empresa
 * quando é o solicitante, está em cópia ou tem ve_chamados_empresa.
 */
function pode_ver_chamado(array $chamado): bool
{
    $u = usuario();
    if (!$u) return false;
    if (eh_equipe()) return true;
    if ((int) $chamado['empresa_id'] !== (int) $u['empresa_id']) return false;
    if ($u['ve_chamados_empresa'] || (int) $chamado['solicitante_id'] === (int) $u['id']) return true;

    $st = getDb()->prepare('SELECT 1 FROM chamado_copias WHERE chamado_id = ? AND (usuario_id = ? OR email = ?)');
    $st->execute([$chamado['id'], $u['id'], $u['email']]);
    return (bool) $st->fetchColumn();
}

/** Grava uma linha do histórico (botão Detalhes). $autorId nulo = sistema. */
function registrar_historico(int $chamadoId, string $campo, ?string $anterior, ?string $novo, ?int $autorId, ?string $motivo = null): void
{
    getDb()->prepare('INSERT INTO chamado_historico (chamado_id, campo, valor_anterior, valor_novo, autor_id, motivo) VALUES (?,?,?,?,?,?)')
        ->execute([$chamadoId, $campo, $anterior, $novo, $autorId, $motivo]);
}

/** Rótulo do status com a justificativa, como no Movidesk: "Aguardando » Retorno do cliente". */
function rotulo_status(string $status, ?string $justificativa): string
{
    $r = STATUS[$status] ?? $status;
    if ($justificativa && isset(JUSTIFICATIVAS[$justificativa])) $r .= ' » ' . JUSTIFICATIVAS[$justificativa];
    return $r;
}

/**
 * Muda o status, preenche as datas de controle e grava o histórico.
 * Não faz nada se o status e a justificativa já forem os mesmos.
 */
function mudar_status(array $chamado, string $novo, ?string $justificativa, ?int $autorId, ?string $motivo = null): void
{
    if ($chamado['status'] === $novo && ($chamado['justificativa'] ?? null) === $justificativa) return;

    $campos = ['status = ?', 'justificativa = ?'];
    $valores = [$novo, $justificativa];

    $campos[] = 'aguardando_desde = ?';
    $valores[] = $novo === 'aguardando' ? date('Y-m-d H:i:s') : null;

    if ($novo === 'resolvido') { $campos[] = 'resolvido_em = NOW()'; }
    if ($novo === 'fechado')   { $campos[] = 'fechado_em = NOW()'; }
    if (in_array($novo, STATUS_PENDENTES, true)) { $campos[] = 'resolvido_em = NULL'; $campos[] = 'fechado_em = NULL'; }

    $valores[] = $chamado['id'];
    getDb()->prepare('UPDATE chamados SET ' . implode(', ', $campos) . ' WHERE id = ?')->execute($valores);

    registrar_historico(
        (int) $chamado['id'], 'status',
        rotulo_status($chamado['status'], $chamado['justificativa'] ?? null),
        rotulo_status($novo, $justificativa),
        $autorId, $motivo
    );
}

/**
 * Status que a equipe pode escolher: chave da tela => [status, justificativa].
 * "Aguardando » Chamado TOTVS" criado em 12/12/2026 (Felipe): espera a TOTVS,
 * não resolve sozinho pelo prazo e a resposta do cliente não muda o status.
 */
const STATUS_EQUIPE = [
    'novo'             => ['novo', null],
    'em_atendimento'   => ['em_atendimento', null],
    'aguardando'       => ['aguardando', 'retorno_cliente'],
    'aguardando_totvs' => ['aguardando', 'chamado_totvs'],
    'resolvido'        => ['resolvido', null],
    'cancelado'        => ['cancelado', null],
];

/** Chave de STATUS_EQUIPE que corresponde ao status atual do chamado. */
function chave_status(array $c): string
{
    if ($c['status'] === 'aguardando') return ($c['justificativa'] ?? null) === 'chamado_totvs' ? 'aguardando_totvs' : 'aguardando';
    return $c['status'];
}

/**
 * Status escolhido pelo consultor. Resolvido abre o registro do
 * Concordo / Não concordo e devolve o token dos links do e-mail (só o hash fica no banco).
 */
function aplicar_status_equipe(array $chamado, string $status, int $autorId): ?string
{
    if (!array_key_exists($status, STATUS_EQUIPE)) return null;
    $antes = $chamado['status'];
    [$novo, $justificativa] = STATUS_EQUIPE[$status];
    mudar_status($chamado, $novo, $justificativa, $autorId);
    if ($novo === 'resolvido' && $antes !== 'resolvido') {
        $token = bin2hex(random_bytes(24));
        getDb()->prepare('INSERT INTO aprovacoes_resolucao (chamado_id, token_hash) VALUES (?, ?)')
            ->execute([$chamado['id'], hash('sha256', $token)]);
        return $token;
    }
    return null;
}

/**
 * Campos que a equipe precisa preencher antes de agir no chamado (decisão do Felipe, 12/12/2026).
 * Equipe saiu da classificação em 12/12/2026: cada consultor da Newsiga atende várias áreas,
 * e a equipe só repetia o serviço. A coluna chamados.equipe_id fica no banco, sem uso.
 */
const CAMPOS_CLASSIFICACAO = [
    'servico_id'     => 'Serviço',
    'categoria_id'   => 'Categoria',
    'urgencia'       => 'Urgência',
    'responsavel_id' => 'Responsável',
];

/** Nomes dos campos de classificação ainda vazios. */
function falta_classificar(array $chamado): array
{
    $falta = [];
    foreach (CAMPOS_CLASSIFICACAO as $campo => $nome) {
        if (empty($chamado[$campo])) $falta[] = $nome;
    }
    return $falta;
}

/**
 * A equipe só registra ação, apontamento ou mudança de status (exceto cancelar)
 * em chamado classificado. Responde 422 com os campos que faltam.
 */
function exigir_classificado(array $chamado): void
{
    $falta = falta_classificar($chamado);
    if (!$falta) return;
    $db = getDb();
    if ($db->inTransaction()) $db->rollBack();
    responder(['erro' => 'Classifique o ticket antes de registrar ações. Falta preencher: ' . implode(', ', $falta) . '.',
               'falta_classificar' => $falta], 422);
}

/**
 * A equipe só age (ação, apontamento, classificação, status) em chamado Novo,
 * Em atendimento ou Aguardando. Resolvido, Fechado e Cancelado ficam travados
 * (decisão do Felipe, 12/12/2026). A resposta do cliente em Resolvido continua
 * reabrindo o chamado.
 */
function exigir_editavel(array $chamado): void
{
    if (in_array($chamado['status'], STATUS_PENDENTES, true)) return;
    $db = getDb();
    if ($db->inTransaction()) $db->rollBack();
    responder(['erro' => 'Ticket ' . mb_strtolower(STATUS[$chamado['status']] ?? $chamado['status']) . ': não aceita mais ações, apontamentos nem alterações.'], 422);
}

/** Marca a última ação do chamado (ordena listas e painéis). */
function tocar_chamado(int $chamadoId): void
{
    getDb()->prepare('UPDATE chamados SET ultima_acao_em = NOW() WHERE id = ?')->execute([$chamadoId]);
}

/**
 * Cliente respondeu (portal, e-mail ou "Não concordo"): o ticket fica destacado e toca o aviso
 * sonoro da equipe até o responsável abri-lo (chamado-dados.php). Migração 005.
 */
function marcar_cliente_respondeu(int $chamadoId): void
{
    getDb()->prepare('UPDATE chamados SET cliente_respondeu_em = NOW() WHERE id = ?')->execute([$chamadoId]);
}

/**
 * E-mails em cópia digitados (separados por vírgula, ponto e vírgula, espaço ou linha):
 * válidos, minúsculos, sem repetição, no máximo 10. Problemas vão para $erros.
 */
function ler_copias(string $texto, array &$erros): array
{
    $copias = [];
    foreach (preg_split('/[\s,;]+/', $texto, -1, PREG_SPLIT_NO_EMPTY) as $email) {
        $email = strtolower($email);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $erros[] = "E-mail em cópia inválido: $email"; continue; }
        $copias[$email] = true;
    }
    if (count($copias) > 10) $erros[] = 'No máximo 10 pessoas em cópia.';
    return array_keys($copias);
}

/** "Equipe » Consultor" do responsável, para histórico e telas. */
function rotulo_responsavel(?int $equipeId, ?int $responsavelId): string
{
    if (!$responsavelId && !$equipeId) return 'Não informado';
    $db = getDb();
    $partes = [];
    if ($equipeId) {
        $st = $db->prepare('SELECT nome FROM equipes WHERE id = ?');
        $st->execute([$equipeId]);
        $partes[] = $st->fetchColumn() ?: '?';
    }
    if ($responsavelId) {
        $st = $db->prepare('SELECT nome FROM usuarios WHERE id = ?');
        $st->execute([$responsavelId]);
        $partes[] = $st->fetchColumn() ?: '?';
    }
    return implode(' » ', $partes);
}
