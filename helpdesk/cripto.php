<?php
/**
 * Criptografia dos Acessos dos clientes (senhas e observações).
 * AES-256-GCM com a chave ACESSOS_CHAVE do config-helpdesk.php (32 bytes em base64),
 * que existe só no servidor. Uma cópia do banco sem a chave não revela nada.
 * Formato gravado: "v1:" + base64(iv 12 bytes | tag 16 bytes | texto cifrado).
 */

const CRIPTO_VERSAO = 'v1';
const CRIPTO_AAD = 'helpdesk-acessos-v1';

/** A chave existe e é válida? (a tela usa para avisar o que falta configurar) */
function cripto_configurada(): bool
{
    if (!defined('ACESSOS_CHAVE')) return false;
    $k = base64_decode((string) ACESSOS_CHAVE, true);
    return $k !== false && strlen($k) === 32;
}

function cripto_chave(): string
{
    if (!cripto_configurada()) {
        throw new RuntimeException('A chave dos acessos (ACESSOS_CHAVE) não está configurada no servidor.');
    }
    return base64_decode((string) ACESSOS_CHAVE, true);
}

function cifrar(?string $texto): ?string
{
    if ($texto === null || $texto === '') return null;
    $iv = random_bytes(12);
    $tag = '';
    $cifrado = openssl_encrypt($texto, 'aes-256-gcm', cripto_chave(), OPENSSL_RAW_DATA, $iv, $tag, CRIPTO_AAD, 16);
    if ($cifrado === false) throw new RuntimeException('Falha ao criptografar.');
    return CRIPTO_VERSAO . ':' . base64_encode($iv . $tag . $cifrado);
}

function decifrar(?string $valor): ?string
{
    if ($valor === null || $valor === '') return null;
    [$versao, $b64] = array_pad(explode(':', $valor, 2), 2, '');
    $bruto = base64_decode($b64, true);
    if ($versao !== CRIPTO_VERSAO || $bruto === false || strlen($bruto) < 29) {
        throw new RuntimeException('Valor criptografado inválido.');
    }
    $texto = openssl_decrypt(substr($bruto, 28), 'aes-256-gcm', cripto_chave(), OPENSSL_RAW_DATA,
                             substr($bruto, 0, 12), substr($bruto, 12, 16), CRIPTO_AAD);
    if ($texto === false) throw new RuntimeException('Não foi possível ler o valor criptografado (chave diferente?).');
    return $texto;
}
