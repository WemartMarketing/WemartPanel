<?php

declare(strict_types=1);

namespace Wemart\Painel\Repository;

use PDO;
use Wemart\Painel\Support\Database;

final class CacheRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** @return array{data:array,fetched_at:string,age:int}|null */
    public function get(int $accountId, string $key): ?array
    {
        $statement = $this->pdo->prepare('SELECT payload, fetched_at FROM wsp_metrics_cache WHERE account_id = ? AND cache_key = ?');
        $statement->execute([$accountId, $key]);
        $row = $statement->fetch();
        $data = $row === false ? null : json_decode($row['payload'], true);
        if (!is_array($data)) {
            return null;
        }
        return ['data' => $data, 'fetched_at' => $row['fetched_at'], 'age' => time() - (int) strtotime($row['fetched_at'] . ' UTC')];
    }

    public function put(int $accountId, string $key, array $data): void
    {
        $this->pdo->prepare(
            'INSERT INTO wsp_metrics_cache (account_id, cache_key, payload, fetched_at) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE payload = VALUES(payload), fetched_at = VALUES(fetched_at)'
        )->execute([$accountId, $key, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), Database::now()]);
    }

    /** Evita que duas abas atualizem a mesma conta ao mesmo tempo. */
    public function lock(int $accountId, int $waitSeconds): bool
    {
        $statement = $this->pdo->prepare('SELECT GET_LOCK(CONCAT(\'wsp_\', LEFT(MD5(DATABASE()), 12), \'_\', ?), ?)');
        $statement->execute([(string) $accountId, $waitSeconds]);
        return (int) $statement->fetchColumn() === 1;
    }

    public function unlock(int $accountId): void
    {
        $statement = $this->pdo->prepare('SELECT RELEASE_LOCK(CONCAT(\'wsp_\', LEFT(MD5(DATABASE()), 12), \'_\', ?))');
        $statement->execute([(string) $accountId]);
        $statement->fetchColumn();
    }

    public function prune(): void
    {
        $this->pdo->exec('DELETE FROM wsp_metrics_cache WHERE fetched_at < UTC_TIMESTAMP() - INTERVAL 30 DAY');
    }
}
