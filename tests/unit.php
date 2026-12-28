<?php

declare(strict_types=1);

use Wemart\Painel\Meta\MetaAdsService;
use Wemart\Painel\Meta\MetaApiException;
use Wemart\Painel\Meta\MetaClient;
use Wemart\Painel\Metrics\{Classifier, MetricCatalog, MetricsNormalizer, Period, ResultTypes};
use Wemart\Painel\Service\DashboardService;
use Wemart\Painel\Support\{Config, Crypto, Logger, Money, UserError};
use Wemart\Painel\Tests\FakeGraph;

Config::override([]);
$limits = ['blue_max' => 20.0, 'green_max' => 30.0, 'yellow_max' => 50.0];

test('classificação respeita as bordas das faixas', static function () use ($limits): void {
    $cases = [['0', 'blue'], ['19.99', 'blue'], ['20', 'green'], ['29.99', 'green'], ['30', 'yellow'], ['49.99', 'yellow'], ['50', 'red'], ['900', 'red'], ['19.996', 'green']];
    foreach ($cases as [$cost, $level]) {
        same($level, Classifier::classify((float) $cost, $limits), "custo {$cost}:");
    }
    same('none', Classifier::classify(null, $limits));
});

test('limites precisam ser válidos, não negativos e crescentes', static function (): void {
    same(['blue_max' => 1200.5, 'green_max' => 1500.0, 'yellow_max' => 2000.0], Classifier::validate(['blue_max' => '1.200,50', 'green_max' => 'R$ 1.500', 'yellow_max' => '2000.00']));
    $invalid = [
        [['blue_max' => '30', 'green_max' => '20', 'yellow_max' => '50'], 'green_max'],
        [['blue_max' => '20', 'green_max' => '20', 'yellow_max' => '50'], 'green_max'],
        [['blue_max' => '10', 'green_max' => '20', 'yellow_max' => '20'], 'yellow_max'],
        [['blue_max' => '-1', 'green_max' => '20', 'yellow_max' => '50'], 'blue_max'],
        [['blue_max' => 'abc', 'green_max' => '20', 'yellow_max' => '50'], 'blue_max'],
        [['blue_max' => '10', 'green_max' => '20'], 'yellow_max'],
        [['blue_max' => ['x'], 'green_max' => '20', 'yellow_max' => '50'], 'blue_max'],
    ];
    foreach ($invalid as [$input, $field]) {
        $error = throws(UserError::class, static fn () => Classifier::validate($input));
        same(true, isset($error->fields[$field]), $field);
    }
});

test('valores em reais', static function (): void {
    foreach (['1.234,56' => 1234.56, '20' => 20.0, '20,5' => 20.5, '20.50' => 20.5, '1.500' => 1500.0, '0' => 0.0] as $text => $value) {
        same($value, Money::parse((string) $text), (string) $text);
    }
    foreach (['', '1,2,3', '1e5', '12.34.56', '10,999', 'INF'] as $text) {
        same(null, Money::parse($text), $text);
    }
});

test('períodos seguem o fuso da conta', static function (): void {
    $now = new DateTimeImmutable('2026-03-01T02:30:00Z'); // ainda 28/02 em São Paulo
    $range = static function (string $preset, string $zone = 'America/Sao_Paulo') use ($now): array {
        $period = Period::resolve($preset, null, null, $zone, $now);
        return [$period->since, $period->until, $period->includesToday];
    };
    same(['2026-02-28', '2026-02-28', true], $range('today'));
    same(['2026-03-01', '2026-03-01', true], $range('today', 'Europe/Lisbon'));
    same(['2026-02-27', '2026-02-27', false], $range('yesterday'));
    same(['2026-02-21', '2026-02-27', false], $range('last_7d'));
    same(['2026-01-29', '2026-02-27', false], $range('last_30d'));
    same(['2026-02-01', '2026-02-28', true], $range('this_month'));
    same(['2026-01-01', '2026-01-31', false], $range('last_month'));
    same(['2026-02-01', '2026-02-28', false], $range('last_month', 'Europe/Lisbon'));
});

test('período personalizado', static function (): void {
    $now = new DateTimeImmutable('2026-12-28T15:00:00Z');
    $custom = static fn (?string $a, ?string $b) => Period::resolve('custom', $a, $b, 'America/Sao_Paulo', $now);
    $period = $custom('2026-11-10', '2026-12-02');
    same(['2026-11-10', '2026-12-02', false], [$period->since, $period->until, $period->includesToday]);
    same('2026-12-28', $custom('2026-12-28', '2026-12-28')->since);
    same('2026-12-28', $custom('2026-12-01', '2026-12-29')->until, 'limita ao dia atual da conta:');
    foreach ([[null, null], ['2026-12-10', '2026-12-01'], ['2027-02-01', '2027-02-02'], ['2026-02-30', '2026-03-01'], ['2020-01-01', '2026-01-01'], ['10/12/2026', '2026-12-20']] as [$a, $b]) {
        throws(UserError::class, static fn () => $custom($a, $b));
    }
});

test('resultado oficial da Meta tem prioridade', static function (): void {
    $metrics = MetricsNormalizer::normalize(['adsets' => []], [
        'spend' => '100.00',
        'results' => [['indicator' => 'actions:lead', 'values' => [['value' => '8', 'attribution_windows' => ['default']]]]],
        'cost_per_result' => [['indicator' => 'actions:lead', 'values' => [['value' => '12.5', 'attribution_windows' => ['default']]]]],
        'actions' => [['action_type' => 'lead', 'value' => '9']],
    ]);
    same([8.0, 12.5, 'Leads'], [$metrics['results'], $metrics['cost_per_result'], $metrics['result_type']['label']]);
});

test('ações equivalentes não são somadas', static function (): void {
    $campaign = ['adsets' => [['effective_status' => 'ACTIVE', 'optimization_goal' => 'LEAD_GENERATION']]];
    $metrics = MetricsNormalizer::normalize($campaign, ['spend' => '90', 'actions' => [
        ['action_type' => 'onsite_conversion.lead_grouped', 'value' => '3'],
        ['action_type' => 'lead', 'value' => '3'],
        ['action_type' => 'link_click', 'value' => '50'],
    ]]);
    same([3.0, 30.0], [$metrics['results'], $metrics['cost_per_result']]);
});

test('sem resultados e sem veiculação nunca geram custo', static function (): void {
    $campaign = ['adsets' => [['effective_status' => 'ACTIVE', 'optimization_goal' => 'LEAD_GENERATION']]];
    $none = MetricsNormalizer::normalize($campaign, ['spend' => '50', 'results' => [['indicator' => 'actions:lead']]]);
    same([50.0, 0.0, null], [$none['spend'], $none['results'], $none['cost_per_result']]);
    $empty = MetricsNormalizer::normalize($campaign, null);
    same([false, null, null, null], [$empty['has_delivery'], $empty['spend'], $empty['results'], $empty['cost_per_result']]);
    $missing = MetricsNormalizer::normalize($campaign, ['impressions' => '10', 'actions' => [['action_type' => 'lead', 'value' => '2']]]);
    same([null, 2.0, null], [$missing['spend'], $missing['results'], $missing['cost_per_result']], 'gasto ausente:');
});

test('tipos ambíguos ou desconhecidos não viram resultado', static function (): void {
    $row = ['spend' => '10', 'actions' => [['action_type' => 'link_click', 'value' => '5']]];
    $mixed = ['adsets' => [['effective_status' => 'ACTIVE', 'optimization_goal' => 'LINK_CLICKS'], ['effective_status' => 'ACTIVE', 'optimization_goal' => 'LANDING_PAGE_VIEWS']]];
    $metrics = MetricsNormalizer::normalize($mixed, $row);
    same([null, true], [$metrics['results'], $metrics['result_ambiguous']]);
    same(null, MetricsNormalizer::normalize(['adsets' => [['optimization_goal' => 'DERIVED_EVENTS']]], $row)['result_type']);
    $chosen = MetricsNormalizer::normalize($mixed, $row, 'link_click');
    same([5.0, 2.0, false], [$chosen['results'], $chosen['cost_per_result'], $chosen['result_ambiguous']]);
});

test('eventos do pixel e conversões personalizadas', static function (): void {
    $type = static fn (string $goal, array $object = []) => ResultTypes::fromAdset(['optimization_goal' => $goal, 'promoted_object' => $object]);
    same('purchase', $type('OFFSITE_CONVERSIONS', ['custom_event_type' => 'PURCHASE']));
    same('purchase', $type('VALUE'));
    same('offsite_conversion.custom.77', $type('OFFSITE_CONVERSIONS', ['custom_conversion_id' => '77', 'custom_event_type' => 'OTHER']));
    same(null, $type('OFFSITE_CONVERSIONS'));
    same('conversation', ResultTypes::fromIndicator('actions:onsite_conversion.messaging_conversation_started_7d'));
    same('reach', ResultTypes::fromIndicator('reach'));
});

test('alcance usa custo por mil', static function (): void {
    $metrics = MetricsNormalizer::normalize(['adsets' => [['optimization_goal' => 'REACH']]], ['spend' => '50', 'reach' => '10000']);
    same([10000.0, 5.0, true], [$metrics['results'], $metrics['cost_per_result'], $metrics['result_type']['per_mille']]);
});

test('campanhas encerradas pela data não contam como ativas', static function (): void {
    $now = strtotime('2026-12-28T12:00:00Z');
    $campaigns = [
        ['id' => 'a', 'effective_status' => 'ACTIVE'],
        ['id' => 'b', 'effective_status' => 'ACTIVE', 'stop_time' => '2026-12-27T23:59:59-0300'],
        ['id' => 'c', 'effective_status' => 'ACTIVE', 'adsets' => [['end_time' => '2026-12-01T00:00:00-0300'], ['end_time' => '2027-01-01T00:00:00-0300']]],
        ['id' => 'd', 'effective_status' => 'ACTIVE', 'adsets' => [['end_time' => '2026-12-01T00:00:00-0300']]],
        ['id' => 'e', 'effective_status' => 'PAUSED'],
        ['id' => 'f', 'effective_status' => 'ACTIVE', 'stop_time' => '1969-12-31T21:00:00-0300'],
    ];
    same(['a', 'c', 'f'], array_column(DashboardService::running($campaigns, $now), 'id'));
});

test('criptografia', static function (): void {
    $crypto = new Crypto(str_repeat('ab', 32));
    $stored = $crypto->encrypt('segredo', 'conta:1');
    same(false, strpos($stored, 'segredo'));
    same('segredo', $crypto->decrypt($stored, 'conta:1'));
    same(null, $crypto->decrypt($stored, 'conta:2'));
    same(null, (new Crypto(str_repeat('cd', 32)))->decrypt($stored, 'conta:1'));
    same(null, $crypto->decrypt('lixo', 'conta:1'));
    same(true, $stored !== $crypto->encrypt('segredo', 'conta:1'));
});

test('logs não guardam tokens', static function (): void {
    $token = FakeGraph::TOKEN;
    foreach (["Erro {$token}", "https://x/?access_token={$token}&a=1", "Authorization: Bearer {$token}", '{"access_token":"abc123"}'] as $text) {
        $clean = Logger::sanitize($text);
        same(false, strpos($clean, $token) || strpos($clean, 'abc123'), $clean);
    }
});

test('cliente percorre páginas, usa Bearer e nunca põe o token na URL', static function (): void {
    $graph = new FakeGraph();
    $service = new MetaAdsService(new MetaClient($graph, 0));
    same(9, count($service->campaigns('1000001', FakeGraph::TOKEN)));
    same(5, count($graph->calls));
    $service->insights('1000001', FakeGraph::TOKEN, ['120200000000000001'], '2026-12-01', '2026-12-10');
    foreach ($graph->calls as $url) {
        same(false, strpos($url, FakeGraph::TOKEN));
        same(0, strpos($url, 'https://graph.facebook.com/v'));
    }
});

test('cliente reduz a página quando a Meta pede menos dados', static function (): void {
    $graph = new FakeGraph();
    $graph->failure = 'too_much_once';
    $rows = (new MetaAdsService(new MetaClient($graph, 0)))->insights('1000001', FakeGraph::TOKEN, ['120200000000000001'], '2026-12-01', '2026-12-10');
    same(1, count($rows));
});

test('sem o campo results, interpreta actions', static function (): void {
    $graph = new FakeGraph();
    $graph->failure = 'no_results_field';
    $rows = (new MetaAdsService(new MetaClient($graph, 0)))->insights('1000001', FakeGraph::TOKEN, ['120200000000000001'], '2026-12-01', '2026-12-10');
    same(false, isset($rows['120200000000000001']['results']));
    same(true, isset($rows['120200000000000001']['actions']));
});

test('erros da Meta são traduzidos e a repetição é limitada', static function (): void {
    foreach (['expired' => ['auth', 1], 'rate_limit' => ['rate_limit', 1], 'timeout' => ['timeout', 1], 'server' => ['unavailable', 2]] as $failure => [$category, $calls]) {
        $graph = new FakeGraph();
        $graph->failure = $failure;
        $error = throws(MetaApiException::class, static fn () => (new MetaClient($graph, 0))->get('me', [], FakeGraph::TOKEN));
        same([$category, $calls], [$error->category, count($graph->calls)], $failure);
        same(false, strpos($error->getMessage() . $error->detail, FakeGraph::TOKEN));
        if ($failure === 'rate_limit') {
            same(720, $error->retryAfter);
        }
    }
});

test('verificação da conexão', static function (): void {
    $verify = static fn (string $token, string $id = '1000001') => (new MetaAdsService(new MetaClient(new FakeGraph(), 0)))->verifyConnection($id, $token);
    same('America/Sao_Paulo', $verify(FakeGraph::TOKEN)['timezone_name']);
    same('auth', throws(MetaApiException::class, static fn () => $verify(FakeGraph::TOKEN_EXPIRED))->category);
    same('missing_ads_read', throws(MetaApiException::class, static fn () => $verify(FakeGraph::TOKEN_NO_SCOPE))->metaCode);
    same('permission', throws(MetaApiException::class, static fn () => $verify(FakeGraph::TOKEN_NO_ACCOUNT))->category);
    same('permission', throws(MetaApiException::class, static fn () => $verify(FakeGraph::TOKEN, '999999'))->category);
});

test('catálogo de métricas é completo e coerente', static function (): void {
    $catalog = MetricCatalog::all();
    same(['Resultados', 'Custo por resultado', 'CPM', 'CPC', 'CTR', 'Valor gasto', 'Orçamento'], array_map(static fn ($id) => $catalog[$id]['label'], MetricCatalog::DEFAULTS));
    same(count($catalog), count(array_unique(array_column($catalog, 'label'))), 'rótulos repetidos:');
    foreach ($catalog as $id => $metric) {
        same(true, $metric['label'] !== '' && $metric['description'] !== '' && in_array('campaign', $metric['levels'], true), $id);
        same(true, in_array($metric['unit'], ['money', 'percent', 'number', 'decimal', 'multiplier', 'text', 'date'], true), $id);
    }
    same(null, MetricCatalog::find('action:lead'));
    same(null, MetricCatalog::find('action:link_click'));
    same('Conversão personalizada 555', MetricCatalog::find('action:offsite_conversion.custom.555')['label']);
});

test('métricas calculadas e ausentes', static function (): void {
    $values = static function (?array $row, array $campaign = [], string $currency = 'BRL'): array {
        return MetricCatalog::values($campaign, $row, MetricsNormalizer::normalize($campaign, $row), 'Ativa', $currency);
    };
    $row = $values(['spend' => '50', 'impressions' => '10000', 'inline_link_clicks' => '0']);
    same([5.0, 0.0, false, false], [$row['cpm'], $row['ctr'], isset($row['cpc']), isset($row['purchase'])]);
    same(['budget_type' => null, 'status' => 'Ativa'], ['budget_type' => $values(null)['budget_type'] ?? null, 'status' => $values(null)['status']]);
    $budget = static fn (array $campaign, string $currency = 'BRL') => $values(null, $campaign, $currency)['budget'] ?? null;
    same(1500.5, $budget(['daily_budget' => '150050']));
    same(5000.0, $budget(['lifetime_budget' => '5000'], 'JPY'));
    $adset = static fn (string $status, array $extra) => ['status' => $status] + $extra;
    same(30.0, $budget(['adsets' => [$adset('ACTIVE', ['daily_budget' => '1000']), $adset('ACTIVE', ['daily_budget' => '2000']), $adset('PAUSED', ['daily_budget' => '9000'])]]));
    same(null, $budget(['adsets' => [$adset('ACTIVE', ['daily_budget' => '1000']), $adset('ACTIVE', ['lifetime_budget' => '2000'])]]), 'diário e vitalício não se somam:');
    same('2026-11-01', $values(null, ['start_time' => '2026-11-01T23:30:00-0300'])['start_date']);
});

test('nenhum segredo nos arquivos versionáveis', static function (): void {
    $files = array_filter(explode("\n", (string) shell_exec('cd ' . escapeshellarg(WSP_ROOT) . ' && git ls-files --cached --others --exclude-standard')));
    same(true, count($files) > 20);
    foreach ($files as $file) {
        same(false, in_array(basename($file), ['config.php', 'wemart-panel-config.php', '.env'], true), $file);
        $text = is_file(WSP_ROOT . '/' . $file) ? (string) file_get_contents(WSP_ROOT . '/' . $file) : '';
        same(0, preg_match('/EA[A-Z][A-Za-z0-9]{60,}/', $text), $file);
        same(0, preg_match('/[\'"][0-9a-f]{64}[\'"]/', $text), $file);
    }
});
