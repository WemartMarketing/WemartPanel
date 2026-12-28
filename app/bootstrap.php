<?php

declare(strict_types=1);

use Wemart\Painel\Support\Logger;

const WSP_ROOT = __DIR__ . '/..';

ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
error_reporting(E_ALL);
date_default_timezone_set('UTC');

spl_autoload_register(static function (string $class): void {
    $prefix = 'Wemart\\Painel\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if ((error_reporting() & $severity) === 0) {
        return false;
    }
    if (in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED, E_NOTICE, E_USER_NOTICE], true)) {
        Logger::write('notice', $message . ' em ' . basename($file) . ':' . $line);
        return true;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});
