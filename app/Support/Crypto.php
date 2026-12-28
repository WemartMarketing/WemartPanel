<?php

declare(strict_types=1);

namespace Wemart\Painel\Support;

/** Criptografia autenticada (AES-256-GCM) dos tokens de acesso. */
final class Crypto
{
    private const CIPHER = 'aes-256-gcm';
    private const PREFIX = 'v1:';

    private string $key;

    public function __construct(string $hexKey)
    {
        if (preg_match('/^[0-9a-f]{64}$/i', $hexKey) !== 1) {
            throw new SetupError('A chave de criptografia (encryption_key) deve ter 64 caracteres hexadecimais.');
        }
        $this->key = (string) hex2bin($hexKey);
    }

    /** $context amarra o texto cifrado à conta: o valor não funciona se copiado para outra linha. */
    public function encrypt(string $plain, string $context): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag, $context, 16);
        if ($cipher === false) {
            throw new SetupError('Não foi possível criptografar o token neste servidor.');
        }
        return self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    public function decrypt(string $stored, string $context): ?string
    {
        if (strncmp($stored, self::PREFIX, 3) !== 0) {
            return null;
        }
        $raw = base64_decode(substr($stored, 3), true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $plain = openssl_decrypt(substr($raw, 28), self::CIPHER, $this->key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $context);
        return $plain === false ? null : $plain;
    }
}
