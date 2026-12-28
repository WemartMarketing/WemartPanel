<?php

declare(strict_types=1);

namespace Wemart\Painel\Support;

final class Requirements
{
    public const PHP_VERSION = '8.1.0';
    public const EXTENSIONS = ['curl', 'openssl', 'pdo_mysql', 'mbstring', 'json'];

    /** @return array<int,array{label:string,ok:bool}> */
    public static function check(): array
    {
        $checks = [['label' => 'PHP ' . substr(self::PHP_VERSION, 0, 3) . ' ou superior (atual: ' . PHP_VERSION . ')', 'ok' => version_compare(PHP_VERSION, self::PHP_VERSION, '>=')]];
        foreach (self::EXTENSIONS as $extension) {
            $checks[] = ['label' => 'Extensão ' . $extension, 'ok' => extension_loaded($extension)];
        }
        $checks[] = ['label' => 'Criptografia AES-256-GCM', 'ok' => function_exists('openssl_get_cipher_methods') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true)];
        $checks[] = ['label' => 'Pasta storage/logs com permissão de escrita', 'ok' => is_writable(WSP_ROOT . '/storage/logs')];
        return $checks;
    }

    public static function met(): bool
    {
        return !in_array(false, array_column(self::check(), 'ok'), true);
    }
}
