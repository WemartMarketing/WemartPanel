<?php

declare(strict_types=1);

namespace Wemart\Painel\Repository;

use PDO;
use Wemart\Painel\Support\Database;
use Wemart\Painel\Support\Logger;

/** Histórico de atualizações e erros. As mensagens são sanitizadas antes de gravar. */
final class SyncLogRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function add(?int $accountId, string $event, string $level, string $message, string $code = ''): void
    {
        $this->pdo->prepare('INSERT INTO wsp_sync_log (account_id, event, level, error_code, message, created_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$accountId, $event, $level, $code === '' ? null : mb_substr($code, 0, 30), mb_substr(Logger::sanitize($message), 0, 500), Database::now()]);
    }

    /** @return array<int,array<string,mixed>> */
    public function recent(int $accountId, int $limit = 20): array
    {
        $statement = $this->pdo->prepare('SELECT event, level, error_code, message, created_at FROM wsp_sync_log WHERE account_id = ? ORDER BY id DESC LIMIT ' . $limit);
        $statement->execute([$accountId]);
        return array_map(static function (array $row): array {
            $row['created_at'] = Database::iso($row['created_at']);
            return $row;
        }, $statement->fetchAll());
    }

    public function prune(): void
    {
        $this->pdo->exec('DELETE FROM wsp_sync_log WHERE created_at < UTC_TIMESTAMP() - INTERVAL 90 DAY');
    }
}
