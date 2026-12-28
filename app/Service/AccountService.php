<?php

declare(strict_types=1);

namespace Wemart\Painel\Service;

use PDOException;
use Wemart\Painel\Meta\MetaAdsService;
use Wemart\Painel\Meta\MetaApiException;
use Wemart\Painel\Repository\AccountRepository;
use Wemart\Painel\Repository\SyncLogRepository;
use Wemart\Painel\Support\Crypto;
use Wemart\Painel\Support\Database;
use Wemart\Painel\Support\UserError;

/** Cadastro, verificação e remoção de contas de anúncios. */
final class AccountService
{
    private AccountRepository $accounts;
    private SyncLogRepository $log;
    private MetaAdsService $meta;
    private Crypto $crypto;

    public function __construct(AccountRepository $accounts, SyncLogRepository $log, MetaAdsService $meta, Crypto $crypto)
    {
        $this->accounts = $accounts;
        $this->log = $log;
        $this->meta = $meta;
        $this->crypto = $crypto;
    }

    /** @return array<int,array<string,mixed>> */
    public function list(): array
    {
        return array_map([self::class, 'present'], $this->accounts->all());
    }

    /** Só os campos que o navegador pode receber; o token nunca faz parte deles. */
    public static function present(array $account): array
    {
        return [
            'id' => (int) $account['id'],
            'name' => $account['name'],
            'meta_id' => 'act_' . $account['meta_account_id'],
            'meta_name' => $account['meta_name'],
            'currency' => $account['currency'],
            'timezone' => $account['timezone_name'],
            'status' => $account['status'],
            'last_error' => $account['last_error'],
            'last_synced_at' => Database::iso($account['last_synced_at']),
            'token_expires_at' => Database::iso($account['token_expires_at']),
        ];
    }

    /** @param array<string,mixed> $input */
    public function create(array $input): array
    {
        $errors = [];
        $name = self::name($input, $errors);
        $metaId = self::text($input, 'meta_id');
        if (preg_match('/^(?:act_)?(\d{5,20})$/i', $metaId, $match) !== 1) {
            $errors['meta_id'] = $metaId === '' ? 'Informe o ID da conta de anúncios.' : 'Use o formato act_123456789 ou somente os números.';
        }
        $token = self::token($input, true, $errors);
        if ($errors !== []) {
            throw new UserError('Confira os campos destacados.', 422, 'invalid', $errors);
        }

        $metaId = $match[1];
        if ($this->accounts->existsMetaId($metaId)) {
            throw self::duplicated();
        }
        $meta = $this->verify($metaId, (string) $token, null);
        try {
            $id = $this->accounts->create($name, $metaId, $this->crypto->encrypt((string) $token, self::context($metaId)), $meta);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw self::duplicated();
            }
            throw $e;
        }
        $this->log->add($id, 'account_created', 'info', 'Conta conectada após validação na Meta.');
        return self::present($this->accounts->find($id));
    }

    /** @param array<string,mixed> $input */
    public function update(int $id, array $input): array
    {
        $account = $this->accounts->find($id);
        $errors = [];
        $name = self::name($input, $errors);
        $token = self::token($input, false, $errors);
        if ($errors !== []) {
            throw new UserError('Confira os campos destacados.', 422, 'invalid', $errors);
        }
        if ($token !== null) {
            // O token atual só é substituído depois que o novo passa em todas as verificações.
            $meta = $this->verify($account['meta_account_id'], $token, $id);
            $this->accounts->markVerified($id, $meta, $this->crypto->encrypt($token, self::context($account['meta_account_id'])));
            $this->log->add($id, 'token_replaced', 'info', 'Token substituído após validação na Meta.');
        }
        $this->accounts->rename($id, $name);
        return self::present($this->accounts->find($id));
    }

    /** Testa novamente o token já armazenado. */
    public function check(int $id): array
    {
        $account = $this->accounts->find($id);
        if ($account['status'] === 'rate_limited' && strtotime((string) $account['retry_after'] . ' UTC') > time()) {
            throw new UserError('A Meta limitou as consultas desta conta. Aguarde alguns minutos para testar a conexão.', 429, 'rate_limit');
        }
        try {
            $meta = $this->meta->verifyConnection($account['meta_account_id'], $this->tokenOf($account));
        } catch (MetaApiException $e) {
            $this->accounts->markFailed($id, $e->accountStatus(), $e->getMessage(), max(60, $e->retryAfter));
            $this->log->add($id, 'connection_check', 'error', $e->getMessage() . ' ' . $e->detail, $e->metaCode);
            throw new UserError($e->getMessage(), 422, $e->category);
        }
        $this->accounts->markVerified($id, $meta);
        $this->log->add($id, 'connection_check', 'info', 'Conexão verificada.');
        return self::present($this->accounts->find($id));
    }

    public function delete(int $id): void
    {
        $account = $this->accounts->find($id);
        $this->accounts->delete($id);
        $this->log->add($id, 'account_deleted', 'info', 'Conta act_' . $account['meta_account_id'] . ' removida do painel.');
    }

    public function tokenOf(array $account): string
    {
        $token = $this->crypto->decrypt($account['token_encrypted'], self::context($account['meta_account_id']));
        if ($token === null) {
            throw new MetaApiException('auth', 'O token salvo não pôde ser lido, provavelmente porque a chave de criptografia mudou. Informe o token novamente.', 'decrypt');
        }
        return $token;
    }

    private static function context(string $metaId): string
    {
        return 'wsp-token:' . $metaId;
    }

    /** @return array<string,mixed> */
    private function verify(string $metaId, string $token, ?int $accountId): array
    {
        try {
            return $this->meta->verifyConnection($metaId, $token);
        } catch (MetaApiException $e) {
            $this->log->add($accountId, 'token_validation', 'error', $e->getMessage() . ' ' . $e->detail, $e->metaCode);
            $field = ['auth' => 'token', 'permission' => $e->metaCode === 'missing_ads_read' ? 'token' : 'meta_id'][$e->category] ?? null;
            throw new UserError($e->getMessage(), 422, $e->category, $field === null || ($accountId !== null && $field === 'meta_id') ? [] : [$field => $e->getMessage()]);
        }
    }

    private static function duplicated(): UserError
    {
        return new UserError('Esta conta de anúncios já está cadastrada.', 409, 'duplicated', ['meta_id' => 'Esta conta de anúncios já está cadastrada.']);
    }

    private static function text(array $input, string $field): string
    {
        return is_string($input[$field] ?? null) ? trim($input[$field]) : '';
    }

    private static function name(array $input, array &$errors): string
    {
        $name = self::text($input, 'name');
        if ($name === '' || mb_strlen($name) > 120) {
            $errors['name'] = $name === '' ? 'Informe um nome para a conta.' : 'Use no máximo 120 caracteres.';
        }
        return $name;
    }

    private static function token(array $input, bool $required, array &$errors): ?string
    {
        $token = self::text($input, 'token');
        if ($token === '') {
            if ($required) {
                $errors['token'] = 'Informe o token de acesso.';
            }
            return null;
        }
        if (preg_match('/^[A-Za-z0-9|._\-]{20,1000}$/', $token) !== 1) {
            $errors['token'] = 'O token parece incompleto ou contém caracteres inválidos.';
        }
        return $token;
    }
}
