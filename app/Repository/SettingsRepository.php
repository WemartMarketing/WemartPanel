<?php

declare(strict_types=1);

namespace Wemart\Painel\Repository;

use PDO;
use PDOException;
use Wemart\Painel\Support\Database;

/** Preferências gerais do painel, em pares chave/JSON. */
final class SettingsRepository
{
    private const MISSING_TABLE = '42S02';

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Retorna null se nada foi salvo, inclusive em instalações que ainda não têm a tabela. */
    public function get(string $key): ?array
    {
        try {
            $statement = $this->pdo->prepare('SELECT setting_value FROM wsp_settings WHERE setting_key = ?');
            $statement->execute([$key]);
        } catch (PDOException $e) {
            if ($e->getCode() === self::MISSING_TABLE) {
                return null;
            }
            throw $e;
        }
        $value = json_decode((string) $statement->fetchColumn(), true);
        return is_array($value) ? $value : null;
    }

    public function put(string $key, array $value): void
    {
        try {
            $this->write($key, $value);
        } catch (PDOException $e) {
            if ($e->getCode() !== self::MISSING_TABLE) {
                throw $e;
            }
            // Site atualizado sem rodar a migração: cria somente a tabela que falta.
            Database::runFile($this->pdo, WSP_ROOT . '/database/migrations/001_wsp_settings.sql');
            $this->write($key, $value);
        }
    }

    private function write(string $key, array $value): void
    {
        $this->pdo->prepare(
            'INSERT INTO wsp_settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = VALUES(updated_at)'
        )->execute([$key, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), Database::now()]);
    }
}
