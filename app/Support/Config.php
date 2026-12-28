<?php

declare(strict_types=1);

namespace Wemart\Painel\Support;

final class Config
{
    /** @var array<string,mixed>|null */
    private static ?array $values = null;

    /** @return string[] locais aceitos, em ordem de prioridade */
    public static function candidates(): array
    {
        $paths = [];
        $env = getenv('WEMART_PANEL_CONFIG');
        if (is_string($env) && $env !== '') {
            $paths[] = $env;
        }
        $root = realpath(WSP_ROOT) ?: WSP_ROOT;
        $paths[] = dirname($root) . '/wemart-panel-config.php';
        $paths[] = $root . '/config/config.php';
        return $paths;
    }

    public static function exists(): bool
    {
        return self::file() !== null;
    }

    private static function file(): ?string
    {
        foreach (self::candidates() as $path) {
            // "@": com open_basedir, checar a pasta superior pode gerar um aviso.
            if (@is_file($path) && @is_readable($path)) {
                return $path;
            }
        }
        return null;
    }

    private static function load(): void
    {
        if (self::$values !== null) {
            return;
        }
        $file = self::file();
        if ($file === null) {
            throw new SetupError('O painel ainda não foi configurado. Crie o arquivo de configuração indicado no README.');
        }
        $values = require $file;
        if (!is_array($values)) {
            throw new SetupError('O arquivo de configuração é inválido.');
        }
        self::$values = $values;
    }

    /** @return mixed */
    public static function get(string $path, mixed $default = null): mixed
    {
        self::load();
        $value = self::$values;
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return $default;
            }
            $value = $value[$key];
        }
        return $value;
    }

    /** @param array<string,mixed> $values usado apenas nos testes automatizados */
    public static function override(array $values): void
    {
        self::$values = $values;
    }

    public static function isDevelopment(): bool
    {
        return self::get('environment', 'production') === 'development';
    }

    public static function timezone(): string
    {
        $timezone = (string) self::get('timezone', 'America/Sao_Paulo');
        return in_array($timezone, timezone_identifiers_list(), true) ? $timezone : 'America/Sao_Paulo';
    }
}
