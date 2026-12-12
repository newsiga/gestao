<?php
/**
 * Acessos dos clientes (12/12/2026, Felipe): IP de servidores, credenciais de
 * banco, Protheus, VPN... por empresa. Só a equipe (consultor e admin) vê.
 * Senha e observações ficam criptografadas (cripto.php). Toda exibição ou cópia
 * de senha, inclusão, alteração e exclusão vai para acessos_log, com IP.
 */
require_once __DIR__ . '/cripto.php';

const ACESSO_TIPOS = [
    'servidor' => 'Servidor', 'banco' => 'Banco de dados', 'protheus' => 'Protheus',
    'vpn' => 'VPN', 'acesso_remoto' => 'Acesso remoto', 'outro' => 'Outro',
];

function registrar_acesso_log(PDO $db, ?int $acessoId, int $empresaId, string $acao, ?string $descricao = null): void
{
    $db->prepare('INSERT INTO acessos_log (acesso_id, empresa_id, usuario_id, acao, descricao, ip) VALUES (?,?,?,?,?,?)')
       ->execute([$acessoId, $empresaId, (int) usuario()['id'], $acao, $descricao ? mb_substr($descricao, 0, 255) : null,
                  substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]);
}

function carregar_acesso(PDO $db, int $id): ?array
{
    $st = $db->prepare('SELECT * FROM acessos WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}
