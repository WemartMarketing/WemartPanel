<?php

declare(strict_types=1);

namespace Wemart\Painel\Repository;

use PDO;
use Wemart\Painel\Support\Database;
use Wemart\Painel\Support\UserError;

final class AccountRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** @return array<int,array<string,mixed>> sem a coluna do token */
    public function all(): array
    {
        return $this->pdo->query(
            'SELECT id, name, meta_account_id, meta_name, currency, timezone_name, status, last_error, last_synced_at, token_expires_at
             FROM wsp_accounts ORDER BY name, id'
        )->fetchAll();
    }

    /** @return array<string,mixed> */
    public function find(int $id): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM wsp_accounts WHERE id = ?');
        $statement->execute([$id]);
        $account = $statement->fetch();
        if ($account === false) {
            throw new UserError('Conta não encontrada. Ela pode ter sido removida.', 404, 'not_found');
        }
        return $account;
    }

    public function existsMetaId(string $metaId): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM wsp_accounts WHERE meta_account_id = ?');
        $statement->execute([$metaId]);
        return $statement->fetchColumn() !== false;
    }

    /** @param array<string,mixed> $meta dados confirmados pela Meta */
    public function create(string $name, string $metaId, string $encryptedToken, array $meta): int
    {
        $now = Database::now();
        $this->pdo->prepare(
            'INSERT INTO wsp_accounts (name, meta_account_id, token_encrypted, token_expires_at, meta_name, currency, timezone_name, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, \'connected\', ?, ?)'
        )->execute([$name, $metaId, $encryptedToken, self::date($meta['token_expires_at']), mb_substr($meta['name'], 0, 190), $meta['currency'], $meta['timezone_name'], $now, $now]);
        return (int) $this->pdo->lastInsertId();
    }

    public function rename(int $id, string $name): void
    {
        $this->pdo->prepare('UPDATE wsp_accounts SET name = ?, updated_at = ? WHERE id = ?')->execute([$name, Database::now(), $id]);
    }

    /** Grava o resultado de uma verificação bem-sucedida e, se houver, o novo token. */
    public function markVerified(int $id, array $meta, ?string $encryptedToken = null): void
    {
        $sql = 'UPDATE wsp_accounts SET meta_name = ?, currency = ?, timezone_name = ?, token_expires_at = ?, status = \'connected\', last_error = NULL, retry_after = NULL, updated_at = ?';
        $values = [mb_substr($meta['name'], 0, 190), $meta['currency'], $meta['timezone_name'], self::date($meta['token_expires_at']), Database::now()];
        if ($encryptedToken !== null) {
            $sql .= ', token_encrypted = ?';
            $values[] = $encryptedToken;
        }
        $values[] = $id;
        $this->pdo->prepare($sql . ' WHERE id = ?')->execute($values);
    }

    public function markSynced(int $id, int $pauseSeconds): void
    {
        $this->pdo->prepare('UPDATE wsp_accounts SET status = \'connected\', last_error = NULL, last_synced_at = ?, retry_after = ? WHERE id = ?')
            ->execute([Database::now(), $pauseSeconds > 0 ? self::date(time() + $pauseSeconds) : null, $id]);
    }

    public function markFailed(int $id, string $status, string $message, int $retryAfterSeconds): void
    {
        $this->pdo->prepare('UPDATE wsp_accounts SET status = ?, last_error = ?, retry_after = ? WHERE id = ?')
            ->execute([$status, mb_substr($message, 0, 500), self::date(time() + $retryAfterSeconds), $id]);
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM wsp_accounts WHERE id = ?')->execute([$id]);
    }

    private static function date(?int $timestamp): ?string
    {
        return $timestamp === null ? null : gmdate('Y-m-d H:i:s', $timestamp);
    }
}
