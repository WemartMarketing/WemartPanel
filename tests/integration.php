<?php

declare(strict_types=1);

use Wemart\Painel\Meta\{MetaAdsService, MetaClient};
use Wemart\Painel\Repository\{AccountRepository, CacheRepository, ClassificationRepository, SyncLogRepository};
use Wemart\Painel\Service\{AccountService, DashboardService};
use Wemart\Painel\Support\{Config, Crypto, Database, UserError};
use Wemart\Painel\Tests\FakeGraph;

$name = (string) getenv('WSP_TEST_DB_NAME');
if (substr($name, -5) !== '_test') {
    exit("O banco de testes deve ter nome terminado em _test.\n");
}
Config::override(['db' => [
    'host' => getenv('WSP_TEST_DB_HOST') ?: 'localhost', 'port' => (int) (getenv('WSP_TEST_DB_PORT') ?: 3306), 'name' => $name,
    'user' => (string) getenv('WSP_TEST_DB_USER'), 'password' => (string) getenv('WSP_TEST_DB_PASSWORD'),
]]);
$pdo = Database::connect();
foreach (['wsp_sync_log', 'wsp_metrics_cache', 'wsp_campaign_settings', 'wsp_classification_settings', 'wsp_accounts'] as $table) {
    $pdo->exec("DROP TABLE IF EXISTS {$table}");
}
Database::install($pdo);
Database::install($pdo); // repetir a instalação deve ser seguro

$graph = new FakeGraph();
$accounts = new AccountRepository($pdo);
$classification = new ClassificationRepository($pdo);
$log = new SyncLogRepository($pdo);
$meta = new MetaAdsService(new MetaClient($graph, 0));
$service = new AccountService($accounts, $log, $meta, new Crypto(str_repeat('ab', 32)));
$dashboard = new DashboardService($accounts, $classification, new CacheRepository($pdo), $log, $meta, $service);
$count = static fn (string $table): int => (int) $pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
$age = static fn (int $seconds) => $pdo->exec("UPDATE wsp_metrics_cache SET fetched_at = fetched_at - INTERVAL {$seconds} SECOND");
$campaign = static function (array $data, string $id): array {
    foreach ($data['campaigns'] as $item) {
        if ($item['id'] === $id) {
            return $item;
        }
    }
    throw new RuntimeException("Campanha {$id} ausente");
};
$first = '120200000000000001';
$id = 0;

test('cadastro inválido não salva nada', static function () use ($service, $count): void {
    $error = throws(UserError::class, static fn () => $service->create(['name' => ' ', 'meta_id' => 'act_abc', 'token' => '']));
    same(['name', 'meta_id', 'token'], array_keys($error->fields));
    foreach ([FakeGraph::TOKEN_EXPIRED, FakeGraph::TOKEN_NO_SCOPE, FakeGraph::TOKEN_NO_ACCOUNT] as $token) {
        throws(UserError::class, static fn () => $service->create(['name' => 'Alfa', 'meta_id' => 'act_1000001', 'token' => $token]));
    }
    same(0, $count('wsp_accounts'));
});

test('cadastro válido criptografa e não devolve o token', static function () use ($service, $pdo, &$id): void {
    $account = $service->create(['name' => 'Clínica Alfa', 'meta_id' => 'act_1000001', 'token' => FakeGraph::TOKEN]);
    $id = $account['id'];
    same(['act_1000001', 'connected'], [$account['meta_id'], $account['status']]);
    same(false, strpos((string) json_encode([$account, $service->list()]), FakeGraph::TOKEN));
    $stored = (string) $pdo->query('SELECT token_encrypted FROM wsp_accounts')->fetchColumn();
    same([0, false], [strpos($stored, 'v1:'), strpos($stored, 'EAATESTE')]);
    same('duplicated', throws(UserError::class, static fn () => $service->create(['name' => 'X', 'meta_id' => '1000001', 'token' => FakeGraph::TOKEN]))->errorCode);
});

test('painel mostra só campanhas ativas com os cálculos corretos', static function () use ($dashboard, $campaign, $first, &$id): void {
    $data = $dashboard->load($id, 'custom', '2026-12-01', '2026-12-10', false);
    same([7, null, false], [count($data['campaigns']), $data['error'], $data['stale']]);
    $item = $campaign($data, $first);
    same([600.0, 40.0, 15.0, 'blue'], [$item['spend'], $item['results'], $item['cost_per_result'], $item['classification']]);
    same('green', $campaign($data, '120200000000000002')['classification']);
    same('yellow', $campaign($data, '120200000000000003')['classification']);
    same('red', $campaign($data, '120200000000000004')['classification']);
    same('none', $campaign($data, '120200000000000006')['classification']);
    same([false, 'none'], [$campaign($data, '120200000000000007')['has_delivery'], $campaign($data, '120200000000000007')['classification']]);
});

test('o cache separa períodos e evita consultas repetidas', static function () use ($dashboard, $graph, $campaign, $first, &$id): void {
    $graph->calls = [];
    $dashboard->load($id, 'custom', '2026-12-01', '2026-12-10', false);
    same(0, count($graph->calls), 'mesmo período:');
    $data = $dashboard->load($id, 'custom', '2026-12-01', '2026-12-02', false);
    same(120.0, $campaign($data, $first)['spend']);
    same(true, count($graph->calls) > 0);
    $graph->calls = [];
    $data = $dashboard->load($id, 'custom', '2026-12-01', '2026-12-02', true);
    same([0, true], [count($graph->calls), $data['notice'] !== null], 'atualização manual seguida:');
});

test('falhas mantêm o cache e avisam que está desatualizado', static function () use ($dashboard, $graph, $age, $pdo, &$id): void {
    foreach (['timeout' => 'error', 'expired' => 'auth_error', 'rate_limit' => 'rate_limited'] as $failure => $status) {
        $age(7200);
        $graph->failure = $failure;
        $data = $dashboard->load($id, 'custom', '2026-12-01', '2026-12-10', true);
        same([true, $status, $status, 7], [$data['stale'], $data['error']['status'], $data['account']['status'], count($data['campaigns'])], $failure);
    }
    $graph->calls = [];
    $dashboard->load($id, 'custom', '2026-12-01', '2026-12-10', true);
    same(0, count($graph->calls), 'limite da Meta é respeitado até em atualização manual:');
    $graph->failure = null;
    $pdo->exec('UPDATE wsp_accounts SET retry_after = NULL');
    $data = $dashboard->load($id, 'custom', '2026-12-01', '2026-12-10', true);
    same([null, 'connected'], [$data['error'], $data['account']['status']]);
});

test('período sem cache durante falha não mostra métricas de outro intervalo', static function () use ($dashboard, $graph, $pdo, &$id): void {
    $graph->failure = 'timeout';
    $data = $dashboard->load($id, 'custom', '2026-11-01', '2026-11-05', false);
    same([false, false, null], [$data['has_metrics'], $data['stale'], $data['campaigns'][0]['spend']]);
    same(false, $data['campaigns'][0]['metrics_known']);
    $graph->failure = null;
    $pdo->exec('UPDATE wsp_accounts SET retry_after = NULL');
});

test('limites globais e por campanha persistem, com prioridade para os individuais', static function () use ($dashboard, $classification, $campaign, $first, &$id): void {
    $load = static fn () => $dashboard->load($id, 'custom', '2026-12-01', '2026-12-10', false);
    $classification->saveGlobal(['blue_max' => 5.0, 'green_max' => 10.0, 'yellow_max' => 15.0]);
    same('red', $campaign($load(), $first)['classification']);
    $dashboard->saveCampaign(['account_id' => $id, 'campaign_id' => $first, 'custom_limits' => true, 'blue_max' => '16,00', 'green_max' => '20', 'yellow_max' => '80']);
    $item = $campaign($load(), $first);
    same(['blue', true, 80.0], [$item['classification'], $item['custom_limits'], $item['limits']['yellow_max']]);
    $dashboard->saveCampaign(['account_id' => $id, 'campaign_id' => $first, 'custom_limits' => false, 'result_type' => 'link_click']);
    $item = $campaign($load(), $first);
    same([false, 250.0, 2.4, 'blue'], [$item['custom_limits'], $item['results'], $item['cost_per_result'], $item['classification']]);
    $dashboard->saveCampaign(['account_id' => $id, 'campaign_id' => $first, 'custom_limits' => false, 'result_type' => '']);
    same([], $classification->campaignSettings($id));
    throws(UserError::class, static fn () => $dashboard->saveCampaign(['account_id' => $id, 'campaign_id' => '123', 'custom_limits' => false]));
    $classification->saveGlobal(['blue_max' => 20.0, 'green_max' => 30.0, 'yellow_max' => 50.0]);
});

test('outra moeda não usa limites em reais', static function () use ($service, $dashboard, $campaign): void {
    $usd = $service->create(['name' => 'Gamma', 'meta_id' => '1000003', 'token' => FakeGraph::TOKEN])['id'];
    $target = '120200000000000031';
    $item = $campaign($dashboard->load($usd, 'yesterday', null, null, false), $target);
    same([16.0, 'none', true], [$item['cost_per_result'], $item['classification'], $item['currency_not_comparable']]);
    $dashboard->saveCampaign(['account_id' => $usd, 'campaign_id' => $target, 'custom_limits' => true, 'blue_max' => '10', 'green_max' => '20', 'yellow_max' => '30']);
    same('green', $campaign($dashboard->load($usd, 'yesterday', null, null, false), $target)['classification']);
});

test('troca de token só acontece após validação', static function () use ($service, $accounts, &$id): void {
    throws(UserError::class, static fn () => $service->update($id, ['name' => 'Novo', 'token' => FakeGraph::TOKEN_EXPIRED]));
    same([FakeGraph::TOKEN, 'Clínica Alfa'], [$service->tokenOf($accounts->find($id)), $accounts->find($id)['name']]);
    same('Novo', $service->update($id, ['name' => 'Novo', 'token' => ''])['name']);
    $service->update($id, ['name' => 'Novo', 'token' => FakeGraph::TOKEN_NEW]);
    same(FakeGraph::TOKEN_NEW, $service->tokenOf($accounts->find($id)));
    same('connected', $service->check($id)['status']);
});

test('conta sem campanha ativa', static function () use ($service, $dashboard): void {
    $empty = $service->create(['name' => 'Delta', 'meta_id' => '1000004', 'token' => FakeGraph::TOKEN])['id'];
    $data = $dashboard->load($empty, 'last_7d', null, null, false);
    same([[], true, null], [$data['campaigns'], $data['has_metrics'], $data['error']]);
});

test('nenhum token no histórico, no cache ou no arquivo de log', static function () use ($pdo): void {
    $dump = json_encode([$pdo->query('SELECT * FROM wsp_sync_log')->fetchAll(), $pdo->query('SELECT payload FROM wsp_metrics_cache')->fetchAll(), @file_get_contents(WSP_ROOT . '/storage/logs/app.log')]);
    same(false, strpos((string) $dump, 'EAATESTE'));
});

test('remoção apaga token, cache e limites da conta', static function () use ($service, $count, $pdo): void {
    foreach ($pdo->query('SELECT id FROM wsp_accounts')->fetchAll(PDO::FETCH_COLUMN) as $account) {
        $service->delete((int) $account);
    }
    same([0, 0, 0], [$count('wsp_accounts'), $count('wsp_metrics_cache'), $count('wsp_campaign_settings')]);
    throws(UserError::class, static fn () => $service->delete(99999));
});
