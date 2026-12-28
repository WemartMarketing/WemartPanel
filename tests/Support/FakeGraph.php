<?php

declare(strict_types=1);

namespace Wemart\Painel\Tests;

use Wemart\Painel\Meta\HttpTransport;
use Wemart\Painel\Meta\MetaApiException;

/**
 * Simulação da Graph API usada SOMENTE nos testes. Os dados são fictícios.
 * $failure simula falhas: null | rate_limit | expired | timeout | server | too_much_once | no_results_field
 */
final class FakeGraph implements HttpTransport
{
    public const TOKEN = 'EAATESTEvalido0000000000000000000';
    public const TOKEN_NEW = 'EAATESTEnovo000000000000000000000';
    public const TOKEN_EXPIRED = 'EAATESTEexpirado00000000000000000';
    public const TOKEN_NO_SCOPE = 'EAATESTEsemescopo0000000000000000';
    public const TOKEN_NO_ACCOUNT = 'EAATESTEsemconta00000000000000000';

    public ?string $failure = null;
    /** @var string[] */
    public array $calls = [];
    public int $pageSize = 2;

    public function get(string $url, array $headers): array
    {
        $this->calls[] = $url;
        $path = preg_replace('#^/v[\d.]+/#', '', (string) parse_url($url, PHP_URL_PATH));
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $token = '';
        foreach ($headers as $header) {
            if (stripos($header, 'Authorization: Bearer ') === 0) {
                $token = substr($header, 22);
            }
        }

        if ($token === self::TOKEN_EXPIRED || $this->failure === 'expired') {
            return self::error(401, 190, 463, "Error validating access token {$token}: Session has expired");
        }
        if (!in_array($token, [self::TOKEN, self::TOKEN_NEW, self::TOKEN_NO_SCOPE, self::TOKEN_NO_ACCOUNT], true)) {
            return self::error(400, 190, 0, 'Invalid OAuth access token.');
        }
        if ($this->failure === 'timeout') {
            throw new MetaApiException('timeout', 'A Meta demorou demais para responder. Tente novamente em instantes.', 'curl_28');
        }
        if ($this->failure === 'server') {
            return self::error(500, 2, 0, 'Service temporarily unavailable');
        }
        if ($this->failure === 'rate_limit') {
            return self::error(400, 80004, 2446079, 'There have been too many calls to this ad-account.', ['x-business-use-case-usage' => '{"1":[{"type":"ads_insights","call_count":100,"estimated_time_to_regain_access":12}]}']);
        }

        if ($path === 'me') {
            return self::ok(['id' => '1']);
        }
        if ($path === 'me/permissions') {
            return self::ok(['data' => [['permission' => $token === self::TOKEN_NO_SCOPE ? 'public_profile' : 'ads_read', 'status' => 'granted']]]);
        }
        if ($path === '' && isset($query['ids'])) {
            $found = [];
            foreach (self::accounts() as $account) {
                foreach ($account['campaigns'] as $campaign) {
                    if (in_array($campaign['id'], explode(',', $query['ids']), true)) {
                        $found[$campaign['id']] = $campaign;
                    }
                }
            }
            return self::ok($found);
        }
        if ($path === 'debug_token') {
            return self::ok(['data' => ['is_valid' => true, 'expires_at' => 0]]);
        }
        if (preg_match('#^act_(\d+)(/campaigns|/insights)?$#', $path, $match) !== 1) {
            return self::error(400, 100, 33, 'Unsupported get request.');
        }
        $account = self::accounts()[$match[1]] ?? null;
        if ($account === null || $token === self::TOKEN_NO_ACCOUNT) {
            return self::error(400, 100, 33, 'Unsupported get request. Object does not exist');
        }
        switch ($match[2] ?? '') {
            case '':
                return self::ok(['id' => 'act_' . $match[1], 'account_id' => $match[1], 'account_status' => 1] + $account['info']);
            case '/campaigns':
                $statuses = isset($query['effective_status']) ? json_decode($query['effective_status'], true) : null;
                $items = array_values(array_filter($account['campaigns'], static fn ($item) => $statuses === null || in_array($item['effective_status'], $statuses, true)));
                return self::ok($this->page($items, $query));
            default:
                return $this->insights($account, $query);
        }
    }

    private function insights(array $account, array $query): array
    {
        if (!isset($query['level'])) {
            return self::ok(['data' => []]);
        }
        if ($this->failure === 'too_much_once' && (int) $query['limit'] > 50) {
            return self::error(500, 1, 0, 'Please reduce the amount of data you\'re asking for, then retry your request');
        }
        $fields = explode(',', $query['fields']);
        if ($this->failure === 'no_results_field' && in_array('results', $fields, true)) {
            return self::error(400, 100, 0, '(#100) results is not valid for fields param');
        }
        $range = json_decode($query['time_range'], true);
        $days = (int) round((strtotime($range['until']) - strtotime($range['since'])) / 86400) + 1;
        $filter = json_decode($query['filtering'], true)[0];
        $statuses = array_column($account['campaigns'], 'effective_status', 'id');
        $rows = [];
        foreach ($account['insights'] as $id => $daily) {
            $value = $filter['field'] === 'campaign.id' ? (string) $id : $statuses[$id];
            // Janela opcional [início, fim]: a campanha só teve atividade nesses dias.
            $window = $daily[4] ?? null;
            $activeDays = $window === null ? $days : (int) round((strtotime(min($range['until'], $window[1])) - strtotime(max($range['since'], $window[0]))) / 86400) + 1;
            if (in_array($value, $filter['value'], true) && $activeDays > 0) {
                $rows[] = self::row((string) $id, $daily, $activeDays, $fields);
            }
        }
        return self::ok($this->page($rows, $query));
    }

    /** $daily = [gasto/dia, impressões/dia, ações/dia, indicador oficial ou null] */
    private static function row(string $id, array $daily, int $days, array $fields): array
    {
        [$spend, $impressions, $actions, $indicator] = $daily;
        $spend *= $days;
        $row = [
            'campaign_id' => $id, 'spend' => number_format($spend, 2, '.', ''), 'impressions' => (string) ($impressions * $days),
            'cpm' => $impressions > 0 ? (string) round($spend / ($impressions * $days) * 1000, 6) : null, 'frequency' => '1.666667',
            'cost_per_inline_link_click' => (string) round($spend / ($days * 25), 6), 'inline_link_click_ctr' => $impressions > 0 ? (string) round(2500 / $impressions, 6) : null,
            'video_p25_watched_actions' => [['action_type' => 'video_view', 'value' => (string) (12 * $days)]],
            'reach' => (string) (int) ($impressions * $days * 0.6), 'clicks' => (string) ($days * 40), 'inline_link_clicks' => (string) ($days * 25),
        ];
        $row = array_intersect_key(array_filter($row, static fn ($value) => $value !== null), array_flip($fields));
        foreach ($actions as $type => $count) {
            $row['actions'][] = ['action_type' => $type, 'value' => (string) ($count * $days)];
            $row['cost_per_action_type'][] = ['action_type' => $type, 'value' => (string) round($spend / ($count * $days), 6)];
        }
        if ($indicator !== null && in_array('results', $fields, true)) {
            $name = str_replace('actions:', '', $indicator);
            $count = $indicator === 'reach' ? (int) ($impressions * $days * 0.6) : ($actions[$name] ?? 0) * $days;
            $row['results'] = [['indicator' => $indicator] + ($count > 0 ? ['values' => [['value' => (string) $count, 'attribution_windows' => ['default']]]] : [])];
            if ($count > 0) {
                $row['cost_per_result'] = [['indicator' => $indicator, 'values' => [['value' => (string) round($spend / $count, 6), 'attribution_windows' => ['default']]]]];
            }
        }
        return $row;
    }

    private function page(array $items, array $query): array
    {
        $size = min((int) ($query['limit'] ?? 25), $this->pageSize);
        $offset = isset($query['after']) ? (int) base64_decode($query['after']) : 0;
        $page = ['data' => array_slice($items, $offset, $size)];
        $page['paging']['cursors'] = ['after' => base64_encode((string) ($offset + $size))];
        if ($offset + $size < count($items)) {
            $page['paging']['next'] = 'https://graph.facebook.com/next?access_token=NAO_USAR';
        }
        return $page;
    }

    private static function campaign(string $id, string $name, string $goal, array $promoted = [], array $extra = [], array $adset = []): array
    {
        return $extra + [
            'id' => $id, 'name' => $name, 'objective' => 'OUTCOME_LEADS', 'effective_status' => 'ACTIVE',
            'adsets' => ['data' => [$adset + ['id' => $id . '9', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE', 'daily_budget' => '4500', 'optimization_goal' => $goal, 'promoted_object' => $promoted]]],
        ];
    }

    private static function accounts(): array
    {
        $lead = ['lead' => 4, 'onsite_conversion.lead_grouped' => 4, 'link_click' => 25];
        $talk = 'onsite_conversion.messaging_conversation_started_7d';
        return [
            '1000001' => [
                'info' => ['name' => 'CA Clínica Alfa', 'currency' => 'BRL', 'timezone_name' => 'America/Sao_Paulo'],
                'campaigns' => [
                    self::campaign('120200000000000001', 'Leads | Avaliação odontológica | Zona Sul', 'LEAD_GENERATION', [], ['daily_budget' => '6000']),
                    self::campaign('120200000000000002', 'Leads | Implante | Remarketing 30 dias', 'LEAD_GENERATION'),
                    self::campaign('120200000000000003', 'WhatsApp | Clareamento', 'CONVERSATIONS'),
                    self::campaign('120200000000000004', 'Leads | Lentes de contato dental', 'OFFSITE_CONVERSIONS', ['custom_event_type' => 'LEAD']),
                    self::campaign('120200000000000005', 'WhatsApp | Invisalign com nome de campanha bem comprido para testar quebra', 'CONVERSATIONS'),
                    self::campaign('120200000000000006', 'Leads | Sem resultado ainda', 'LEAD_GENERATION'),
                    self::campaign('120200000000000007', 'Leads | Sem veiculação', 'LEAD_GENERATION'),
                    self::campaign('120200000000000008', 'Pausada', 'LEAD_GENERATION', [], ['effective_status' => 'PAUSED']),
                    // Inativas: cada uma cobre um caso da regra de inclusão.
                    self::campaign('120200000000000051', 'Pausada com resultados', 'LEAD_GENERATION', [], ['effective_status' => 'PAUSED', 'daily_budget' => '5000', 'start_time' => '2026-11-01T08:00:00-0300']),
                    self::campaign('120200000000000052', 'Arquivada só com gasto', 'LEAD_GENERATION', [], ['effective_status' => 'ARCHIVED', 'lifetime_budget' => '90000']),
                    self::campaign('120200000000000053', 'Pausada com resultado sem gasto', 'LEAD_GENERATION', [], ['effective_status' => 'PAUSED']),
                    self::campaign('120200000000000054', 'Pausada só com impressões', 'LEAD_GENERATION', [], ['effective_status' => 'PAUSED']),
                    self::campaign('120200000000000055', 'Excluída com gasto', 'LEAD_GENERATION', [], ['effective_status' => 'DELETED']),
                    self::campaign('120200000000000009', 'Encerrada pela data', 'LEAD_GENERATION', [], ['stop_time' => '2024-01-31T23:59:59-0300']),
                    self::campaign('120200000000000010', 'Conjuntos encerrados', 'LEAD_GENERATION', [], [], ['end_time' => '2024-01-31T23:59:59-0300']),
                ],
                'insights' => [
                    '120200000000000001' => [60.0, 3000, $lead, 'actions:lead'],
                    '120200000000000002' => [100.0, 5000, $lead, 'actions:lead'],
                    '120200000000000003' => [90.0, 2500, [$talk => 2, 'link_click' => 25], 'actions:' . $talk],
                    '120200000000000004' => [165.4, 4100, ['lead' => 3, 'offsite_conversion.fb_pixel_lead' => 2], null],
                    '120200000000000005' => [140.0, 4000, [$talk => 2], 'actions:' . $talk],
                    '120200000000000006' => [35.5, 900, ['link_click' => 3, 'offsite_conversion.custom.555' => 2], 'actions:lead'],
                    '120200000000000051' => [15.0, 800, ['lead' => 1], 'actions:lead', ['2026-12-21', '2026-12-25']],
                    '120200000000000052' => [30.0, 700, ['link_click' => 2], 'actions:lead', ['2026-12-22', '2026-12-22']],
                    '120200000000000053' => [0.0, 0, ['lead' => 2], 'actions:lead', ['2026-12-23', '2026-12-23']],
                    '120200000000000054' => [0.0, 40, ['link_click' => 1], 'actions:lead', ['2026-12-21', '2026-12-27']],
                    '120200000000000055' => [12.0, 300, [], 'actions:lead', ['2026-12-10', '2026-12-12']],
                    '120200000000000009' => [20.0, 300, ['lead' => 1], 'actions:lead', ['2026-12-24', '2026-12-24']],
                ],
            ],
            '1000002' => [
                'info' => ['name' => 'CA Loja Beta', 'currency' => 'BRL', 'timezone_name' => 'America/Manaus'],
                'campaigns' => [
                    self::campaign('120200000000000021', 'Vendas | Catálogo', 'OFFSITE_CONVERSIONS', ['custom_event_type' => 'PURCHASE']),
                    self::campaign('120200000000000022', 'Reconhecimento | Marca', 'REACH'),
                    self::campaign('120200000000000023', 'Tráfego misto', 'LINK_CLICKS', [], ['adsets' => ['data' => [
                        ['id' => '1', 'effective_status' => 'ACTIVE', 'optimization_goal' => 'LINK_CLICKS'],
                        ['id' => '2', 'effective_status' => 'ACTIVE', 'optimization_goal' => 'LANDING_PAGE_VIEWS'],
                    ]]]),
                    self::campaign('120200000000000024', 'Vendas | Conjuntos desligados', 'OFFSITE_CONVERSIONS', ['custom_event_type' => 'PURCHASE'], [], ['effective_status' => 'PAUSED']),
                ],
                'insights' => [
                    '120200000000000021' => [220.0, 9000, ['omni_purchase' => 5, 'purchase' => 5, 'offsite_conversion.fb_pixel_purchase' => 5], 'actions:omni_purchase'],
                    '120200000000000022' => [40.0, 12000, ['link_click' => 10], 'reach'],
                    '120200000000000023' => [30.0, 2000, ['link_click' => 50, 'landing_page_view' => 30], null],
                ],
            ],
            '1000003' => [
                'info' => ['name' => 'Gamma US', 'currency' => 'USD', 'timezone_name' => 'America/New_York'],
                'campaigns' => [self::campaign('120200000000000031', 'Lead Gen | Florida', 'LEAD_GENERATION')],
                'insights' => ['120200000000000031' => [48.0, 1500, ['lead' => 3], 'actions:lead']],
            ],
            '1000004' => [
                'info' => ['name' => 'CA Delta', 'currency' => 'BRL', 'timezone_name' => 'America/Sao_Paulo'],
                'campaigns' => [self::campaign('120200000000000041', 'Pausada', 'LEAD_GENERATION', [], ['effective_status' => 'PAUSED'])],
                'insights' => [],
            ],
        ];
    }

    private static function ok(array $body): array
    {
        return ['status' => 200, 'headers' => ['x-app-usage' => '{"call_count":3,"total_time":2}'], 'body' => (string) json_encode($body)];
    }

    private static function error(int $status, int $code, int $subcode, string $message, array $headers = []): array
    {
        return ['status' => $status, 'headers' => $headers, 'body' => (string) json_encode(['error' => ['message' => $message, 'code' => $code, 'error_subcode' => $subcode]])];
    }
}
