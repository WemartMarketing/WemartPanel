<?php

declare(strict_types=1);

namespace Wemart\Painel\Http;

use Throwable;
use Wemart\Painel\Meta\CurlTransport;
use Wemart\Painel\Meta\MetaAdsService;
use Wemart\Painel\Meta\MetaClient;
use Wemart\Painel\Metrics\Classifier;
use Wemart\Painel\Repository\AccountRepository;
use Wemart\Painel\Repository\CacheRepository;
use Wemart\Painel\Repository\ClassificationRepository;
use Wemart\Painel\Repository\SettingsRepository;
use Wemart\Painel\Repository\SyncLogRepository;
use Wemart\Painel\Service\AccountService;
use Wemart\Painel\Service\DashboardService;
use Wemart\Painel\Service\PanelService;
use Wemart\Painel\Support\AccessGuard;
use Wemart\Painel\Support\Config;
use Wemart\Painel\Support\Crypto;
use Wemart\Painel\Support\Database;
use Wemart\Painel\Support\Logger;
use Wemart\Painel\Support\SetupError;
use Wemart\Painel\Support\UserError;

/** API JSON consumida pelo próprio painel (api.php?action=...). */
final class ApiController
{
    private const READ = ['accounts.list', 'accounts.log', 'dashboard.load', 'classification.get', 'panel.get'];
    private const WRITE = ['accounts.create', 'accounts.update', 'accounts.check', 'accounts.delete', 'classification.save', 'campaign.save', 'panel.save'];

    public static function run(): void
    {
        try {
            AccessGuard::sendHeaders();
            AccessGuard::enforce();
            self::respond(200, ['ok' => true, 'data' => (new self())->dispatch()]);
        } catch (UserError $e) {
            self::respond($e->httpStatus, ['ok' => false, 'error' => ['code' => $e->errorCode, 'message' => $e->getMessage(), 'fields' => (object) $e->fields]]);
        } catch (SetupError $e) {
            Logger::exception($e);
            self::respond(503, ['ok' => false, 'error' => ['code' => 'setup', 'message' => $e->getMessage(), 'fields' => (object) []]]);
        } catch (Throwable $e) {
            Logger::exception($e);
            $missingTable = $e instanceof \PDOException && $e->getCode() === '42S02';
            self::respond($missingTable ? 503 : 500, ['ok' => false, 'error' => [
                'code' => $missingTable ? 'setup' : 'internal',
                'message' => $missingTable ? 'As tabelas do painel ainda não foram criadas. Importe database/schema.sql ou use install.php.' : 'Ocorreu um erro interno. Tente novamente; se continuar, consulte o log do servidor.',
                'fields' => (object) [],
            ]]);
        }
    }

    /** @return mixed */
    private function dispatch(): mixed
    {
        $action = is_string($_GET['action'] ?? null) ? $_GET['action'] : '';
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (!in_array($action, $method === 'POST' ? self::WRITE : self::READ, true) || !in_array($method, ['GET', 'POST'], true)) {
            throw new UserError('Operação não encontrada.', 404, 'not_found');
        }
        self::assertSameOrigin();
        $input = $method === 'POST' ? self::body() : $_GET;

        $pdo = Database::connect();
        $accounts = new AccountRepository($pdo);
        $classification = new ClassificationRepository($pdo);
        $log = new SyncLogRepository($pdo);
        $meta = new MetaAdsService(new MetaClient(new CurlTransport()));
        $accountService = new AccountService($accounts, $log, $meta, new Crypto((string) Config::get('encryption_key', '')));
        $cache = new CacheRepository($pdo);
        $panel = new PanelService(new SettingsRepository($pdo), $cache);
        $dashboard = new DashboardService($accounts, $classification, $cache, $log, $meta, $accountService);
        $id = (int) (is_scalar($input['id'] ?? null) ? $input['id'] : 0);

        switch ($action) {
            case 'accounts.list':
                return ['accounts' => $accountService->list(), 'access_protected' => AccessGuard::isProtected(), 'columns' => $panel->columns()];
            case 'accounts.log':
                return $log->recent($id);
            case 'accounts.create':
                return $accountService->create($input);
            case 'accounts.update':
                return $accountService->update($id, $input);
            case 'accounts.check':
                return $accountService->check($id);
            case 'accounts.delete':
                $accountService->delete($id);
                return null;
            case 'dashboard.load':
                return $dashboard->load($id, self::query('preset'), self::query('since'), self::query('until'), self::query('refresh') === '1', self::query('inactive') === '1');
            case 'classification.get':
                return ['global' => $classification->globalLimits(), 'campaigns' => $dashboard->campaignLimits()];
            case 'panel.get':
                return $panel->editor();
            case 'panel.save':
                return $panel->save($input);
            case 'classification.save':
                $limits = Classifier::validate($input);
                $classification->saveGlobal($limits);
                return $limits;
            default: // campaign.save
                $dashboard->saveCampaign($input);
                return null;
        }
    }

    private static function query(string $name): string
    {
        return is_string($_GET[$name] ?? null) ? $_GET[$name] : '';
    }

    /**
     * Proteção contra CSRF sem sessão: outro site não consegue enviar o cabeçalho próprio
     * sem uma autorização CORS, que este servidor nunca concede.
     */
    private static function assertSameOrigin(): void
    {
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        $originHost = $origin === '' ? '' : parse_url($origin, PHP_URL_HOST) . (parse_url($origin, PHP_URL_PORT) ? ':' . parse_url($origin, PHP_URL_PORT) : '');
        $crossSite = in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin', ['cross-site', 'same-site'], true);
        if (($_SERVER['HTTP_X_WEMART_REQUEST'] ?? '') !== '1' || $crossSite || ($origin !== '' && $originHost !== ($_SERVER['HTTP_HOST'] ?? ''))) {
            throw new UserError('Requisição não autorizada.', 403, 'forbidden');
        }
    }

    /** @return array<string,mixed> */
    private static function body(): array
    {
        if (stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== 0) {
            throw new UserError('Formato de envio inválido.', 415, 'invalid');
        }
        $data = json_decode((string) file_get_contents('php://input', false, null, 0, 65536), true);
        if (!is_array($data)) {
            throw new UserError('Dados enviados são inválidos.', 400, 'invalid');
        }
        return $data;
    }

    private static function respond(int $status, array $payload): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
