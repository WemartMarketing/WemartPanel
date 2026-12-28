<?php

declare(strict_types=1);

namespace Wemart\Painel\Support;

/** Restrições opcionais de acesso (IP e autenticação HTTP) e cabeçalhos de segurança. */
final class AccessGuard
{
    public static function sendHeaders(): void
    {
        header_remove('X-Powered-By');
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store');
    }

    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || ($_SERVER['SERVER_PORT'] ?? '') === '443'
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    public static function enforce(): void
    {
        if (Config::get('force_https', true) && !self::isHttps()) {
            $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
            if (preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $host) !== 1) {
                self::deny(400, 'Requisição inválida.');
            }
            header('Location: https://' . preg_replace('/:\d+$/', '', $host) . ($_SERVER['REQUEST_URI'] ?? '/'), true, 302);
            exit;
        }

        $ips = (array) Config::get('access.allowed_ips', []);
        if ($ips !== [] && !in_array((string) ($_SERVER['REMOTE_ADDR'] ?? ''), $ips, true)) {
            self::deny(403, 'Acesso não autorizado.');
        }

        $user = (string) Config::get('access.http_auth.user', '');
        $hash = (string) Config::get('access.http_auth.password_hash', '');
        if ($user === '' && $hash === '') {
            return;
        }
        // Só um dos dois preenchido é erro de configuração: bloquear é mais seguro que liberar.
        [$givenUser, $givenPassword] = self::credentials();
        $validPassword = $hash !== '' && password_verify($givenPassword, $hash);
        if ($user === '' || !hash_equals($user, $givenUser) || !$validPassword) {
            header('WWW-Authenticate: Basic realm="Wemart Society Painel", charset="UTF-8"');
            self::deny(401, 'Autenticação necessária.');
        }
    }

    public static function isProtected(): bool
    {
        return (string) Config::get('access.http_auth.password_hash', '') !== ''
            || (array) Config::get('access.allowed_ips', []) !== []
            || !empty($_SERVER['REMOTE_USER']);
    }

    /** @return array{0:string,1:string} */
    private static function credentials(): array
    {
        if (isset($_SERVER['PHP_AUTH_USER'])) {
            return [(string) $_SERVER['PHP_AUTH_USER'], (string) ($_SERVER['PHP_AUTH_PW'] ?? '')];
        }
        $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (stripos($header, 'Basic ') === 0) {
            $decoded = base64_decode(substr($header, 6), true);
            if ($decoded !== false && strpos($decoded, ':') !== false) {
                [$user, $password] = explode(':', $decoded, 2);
                return [$user, $password];
            }
        }
        return ['', ''];
    }

    private static function deny(int $status, string $message): void
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=utf-8');
        echo $message;
        exit;
    }
}
