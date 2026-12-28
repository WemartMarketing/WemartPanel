<?php

declare(strict_types=1);

namespace Wemart\Painel\Support;

use PDO;
use PDOException;

final class Database
{
    private static ?PDO $pdo = null;

    public static function connect(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            Config::get('db.host', 'localhost'),
            (int) Config::get('db.port', 3306),
            Config::get('db.name', '')
        );
        try {
            self::$pdo = new PDO($dsn, (string) Config::get('db.user', ''), (string) Config::get('db.password', ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
            ]);
        } catch (PDOException $e) {
            Logger::write('error', 'Conexão com o banco falhou. Código: ' . $e->getCode());
            throw new SetupError('Não foi possível conectar ao banco de dados. Confira host, nome, usuário e senha na configuração.');
        }
        return self::$pdo;
    }

    /** Cria as tabelas a partir de database/schema.sql. Pode ser executado mais de uma vez. */
    public static function install(PDO $pdo): void
    {
        self::runFile($pdo, WSP_ROOT . '/database/schema.sql');
    }

    /** Executa um arquivo .sql do próprio projeto. */
    public static function runFile(PDO $pdo, string $file): void
    {
        $sql = (string) file_get_contents($file);
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? '';
        foreach (preg_split('/;\s*(\n|$)/', $sql) ?: [] as $statement) {
            if (trim($statement) !== '') {
                $pdo->exec($statement);
            }
        }
    }

    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    /** Converte DATETIME em UTC do banco para ISO 8601. */
    public static function iso(?string $datetime): ?string
    {
        return $datetime === null ? null : str_replace(' ', 'T', $datetime) . 'Z';
    }
}
