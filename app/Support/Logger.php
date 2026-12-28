<?php

declare(strict_types=1);

namespace Wemart\Painel\Support;

final class Logger
{
    private const MAX_BYTES = 1048576;

    /** Remove qualquer coisa parecida com credencial antes de gravar ou exibir. */
    public static function sanitize(string $text): string
    {
        $patterns = [
            '/EA[A-Za-z0-9]{20,}/' => '[token removido]',
            '/\b(access_token|input_token|appsecret_proof|client_secret|password|fb_exchange_token)(["\']?\s*[=:]\s*["\']?)[^&\s"\',}]+/i' => '$1$2[removido]',
            '/\b(Bearer|OAuth)\s+[A-Za-z0-9._|\-]{16,}/i' => '$1 [removido]',
            '/[A-Za-z0-9_\-]{80,}/' => '[valor removido]',
        ];
        foreach ($patterns as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? '[mensagem removida]';
        }
        return $text;
    }

    public static function write(string $level, string $message): void
    {
        $file = WSP_ROOT . '/storage/logs/app.log';
        $line = sprintf("[%s] %s: %s\n", gmdate('Y-m-d\TH:i:s\Z'), $level, str_replace(["\r", "\n"], ' ', self::sanitize($message)));
        if (@filesize($file) > self::MAX_BYTES) {
            @rename($file, $file . '.1');
        }
        if (@file_put_contents($file, $line, FILE_APPEND | LOCK_EX) === false) {
            error_log('Wemart Painel ' . rtrim($line));
        }
    }

    public static function exception(\Throwable $e): void
    {
        self::write('error', get_class($e) . ': ' . $e->getMessage() . ' em ' . basename($e->getFile()) . ':' . $e->getLine());
    }
}
