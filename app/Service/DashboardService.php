<?php

declare(strict_types=1);

namespace Wemart\Painel\Service;

use Wemart\Painel\Meta\MetaAdsService;
use Wemart\Painel\Meta\MetaApi;
use Wemart\Painel\Meta\MetaApiException;
use Wemart\Painel\Metrics\CampaignStatus;
use Wemart\Painel\Metrics\Classifier;
use Wemart\Painel\Metrics\MetricCatalog;
use Wemart\Painel\Metrics\MetricsNormalizer;
use Wemart\Painel\Metrics\Period;
use Wemart\Painel\Metrics\ResultTypes;
use Wemart\Painel\Repository\AccountRepository;
use Wemart\Painel\Repository\CacheRepository;
use Wemart\Painel\Repository\ClassificationRepository;
use Wemart\Painel\Repository\SyncLogRepository;
use Wemart\Painel\Support\Config;
use Wemart\Painel\Support\Database;
use Wemart\Painel\Support\UserError;

/** Monta os dados de UMA conta em UM período, combinando cache, Meta e classificação. */
final class DashboardService
{
    private const LOCK_WAIT = 25;
    private const SAME_MOMENT = 30;

    private AccountRepository $accounts;
    private ClassificationRepository $classification;
    private CacheRepository $cache;
    private SyncLogRepository $log;
    private MetaAdsService $meta;
    private AccountService $accountService;

    public function __construct(
        AccountRepository $accounts,
        ClassificationRepository $classification,
        CacheRepository $cache,
        SyncLogRepository $log,
        MetaAdsService $meta,
        AccountService $accountService
    ) {
        $this->accounts = $accounts;
        $this->classification = $classification;
        $this->cache = $cache;
        $this->log = $log;
        $this->meta = $meta;
        $this->accountService = $accountService;
    }

    /**
     * @param bool $withInactive inclui campanhas não ativas que tiveram gasto ou resultado no período
     * @return array<string,mixed>
     */
    public function load(int $accountId, string $preset, ?string $since, ?string $until, bool $force, bool $withInactive = false): array
    {
        $account = $this->accounts->find($accountId);
        $period = Period::resolve($preset, $since, $until, $account['timezone_name']);

        $state = $this->cached($accountId, $period, $withInactive);
        $error = null;
        $notice = null;

        if ($force && !in_array(null, $state, true) && max(array_column($state, 'age')) < (int) Config::get('cache.min_refresh_interval', 60)) {
            $notice = 'Esta conta acabou de ser atualizada. Aguarde um minuto para consultar a Meta de novo.';
        } elseif ($force || !$this->isFresh($state, $period)) {
            [$state, $error] = $this->refresh($account, $period, $force, $withInactive);
            $account = $this->accounts->find($accountId);
        }

        return $this->present($account, $period, $state, $error, $notice);
    }

    /** @return array<string,?array> campaigns, insights e, se pedido, activity */
    private function cached(int $accountId, Period $period, bool $withInactive): array
    {
        $state = [
            'campaigns' => $this->cache->get($accountId, self::campaignsKey()),
            'insights' => $this->cache->get($accountId, self::periodKey('insights:active', $period)),
        ];
        if ($withInactive) {
            $state['activity'] = $this->cache->get($accountId, self::periodKey('insights:inactive', $period));
        }
        return $state;
    }

    private static function campaignsKey(): string
    {
        return MetaApi::fieldsSignature() . ':campaigns:active';
    }

    private static function periodKey(string $kind, Period $period): string
    {
        return MetaApi::fieldsSignature() . ':' . $kind . ':' . $period->since . ':' . $period->until;
    }

    /** @param array<string,?array> $state */
    private function isFresh(array $state, Period $period): bool
    {
        return $this->campaignsFresh($state['campaigns'])
            && $this->insightsFresh($state['insights'], $period, $state['campaigns'])
            && (!array_key_exists('activity', $state) || $this->activityFresh($state['activity'], $state['campaigns']));
    }

    private function campaignsFresh(?array $campaigns): bool
    {
        return $campaigns !== null && $campaigns['age'] < (int) Config::get('cache.current_ttl', 600);
    }

    private function insightsFresh(?array $insights, Period $period, array $campaigns): bool
    {
        $ttl = (int) Config::get($period->includesToday ? 'cache.current_ttl' : 'cache.historical_ttl', 600);
        if ($insights === null || $insights['age'] >= $ttl) {
            return false;
        }
        // Uma campanha ativada depois da consulta não está neste cache: é preciso buscar de novo.
        return array_diff(array_column(self::running($campaigns['data']), 'id'), $insights['data']['campaign_ids']) === [];
    }

    /** Guarda também o status atual, então vale o prazo curto mesmo em períodos encerrados. */
    private function activityFresh(?array $activity, array $campaigns): bool
    {
        if ($activity === null || $activity['age'] >= (int) Config::get('cache.current_ttl', 600)) {
            return false;
        }
        // Se alguma campanha mudou entre ativa e inativa depois da consulta, ela precisa ser refeita.
        $active = array_column(self::running($campaigns['data']), 'id');
        return array_diff($activity['data']['active_ids'], $active) === []
            && array_diff(array_column(self::running($activity['data']['campaigns']), 'id'), $active) === [];
    }

    /** @return array{0:array<string,?array>,1:?array} dados e erro */
    private function refresh(array $account, Period $period, bool $force, bool $withInactive): array
    {
        $id = (int) $account['id'];
        $waiting = $account['retry_after'] !== null && strtotime($account['retry_after'] . ' UTC') > time();
        // Uma atualização manual pode ignorar a pausa curta após erros, mas nunca o limite imposto pela Meta.
        if ($waiting && ($account['status'] === 'rate_limited' || !$force)) {
            // Sem last_error, a conta está saudável e em pausa preventiva por uso alto da API.
            $message = $account['last_error'] ?? 'O uso da API da Meta está perto do limite. O painel volta a consultar em alguns minutos.';
            $category = $account['status'] === 'connected' ? 'rate_limited' : $account['status'];
            return [$this->cached($id, $period, $withInactive), ['status' => $category, 'message' => $message]];
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }
        $started = time();
        if (!$this->cache->lock($id, self::LOCK_WAIT)) {
            return [$this->cached($id, $period, $withInactive), ['status' => 'error', 'message' => 'Outra atualização desta conta ainda está em andamento.']];
        }
        try {
            $state = $this->cached($id, $period, $withInactive);
            $updatedMeanwhile = !in_array(null, $state, true) && min(array_map(static fn (array $entry) => strtotime($entry['fetched_at'] . ' UTC'), $state)) >= $started;
            if ($this->isFresh($state, $period) && (!$force || $updatedMeanwhile)) {
                return [$state, null];
            }
            return $this->fetch($account, $period, $force, $state);
        } finally {
            $this->cache->unlock($id);
        }
    }

    /** @param array<string,?array> $state */
    private function fetch(array $account, Period $period, bool $force, array $state): array
    {
        $id = (int) $account['id'];
        $metaId = $account['meta_account_id'];
        $save = function (string $key, array $data) use ($id): ?array {
            $this->cache->put($id, $key, $data);
            return $this->cache->get($id, $key);
        };
        try {
            $token = $this->accountService->tokenOf($account);
            $needsActivity = array_key_exists('activity', $state)
                && ($force || $state['campaigns'] === null || !$this->activityFresh($state['activity'], $state['campaigns']));

            // Para separar ativas de inativas, a lista de ativas precisa ser do mesmo momento.
            if ($force || !$this->campaignsFresh($state['campaigns']) || ($needsActivity && $state['campaigns']['age'] > self::SAME_MOMENT)) {
                $state['campaigns'] = $save(self::campaignsKey(), $this->meta->campaigns($metaId, $token));
            }
            $activeIds = array_column(self::running($state['campaigns']['data']), 'id');

            if ($force || !$this->insightsFresh($state['insights'], $period, $state['campaigns'])) {
                $rows = $activeIds === [] ? [] : $this->meta->insights($metaId, $token, $activeIds, $period->since, $period->until);
                $state['insights'] = $save(self::periodKey('insights:active', $period), ['campaign_ids' => $activeIds, 'rows' => $rows]);
            }
            if ($needsActivity) {
                $rows = array_diff_key($this->meta->activity($metaId, $token, $period->since, $period->until), array_flip($activeIds));
                $ids = array_map('strval', array_keys($rows));
                $state['activity'] = $save(self::periodKey('insights:inactive', $period), [
                    'active_ids' => $activeIds,
                    'campaigns' => $ids === [] ? [] : $this->meta->campaignsByIds($ids, $token),
                    'rows' => $rows,
                ]);
            }
            $this->accounts->markSynced($id, $this->meta->suggestedPause());
            $this->log->add($id, 'sync', 'info', sprintf('Dados de %s a %s atualizados.', date('d/m/Y', (int) strtotime($period->since)), date('d/m/Y', (int) strtotime($period->until))));
            $this->pruneSometimes();
            return [$state, null];
        } catch (MetaApiException $e) {
            // Consulta recusada ou grande demais é problema do período, não da conexão da conta.
            if (!in_array($e->category, ['invalid', 'too_much_data'], true)) {
                $this->accounts->markFailed($id, $e->accountStatus(), $e->getMessage(), max(30, $e->retryAfter));
            }
            $this->log->add($id, 'sync', 'error', $e->getMessage() . ' ' . $e->detail, $e->metaCode);
            return [$state, ['status' => $e->accountStatus(), 'message' => $e->getMessage()]];
        }
    }

    private function pruneSometimes(): void
    {
        if (random_int(1, 50) === 1) {
            $this->cache->prune();
            $this->log->prune();
        }
    }

    /**
     * @param array<int,array<string,mixed>> $campaigns
     * @return array<int,array<string,mixed>>
     */
    public static function running(array $campaigns, ?int $now = null): array
    {
        return array_values(array_filter($campaigns, static fn (array $campaign): bool => CampaignStatus::isRunning($campaign, $now)));
    }

    /** @param array<string,?array> $state */
    private function present(array $account, Period $period, array $state, ?array $error, ?string $notice): array
    {
        ['campaigns' => $campaigns, 'insights' => $insights] = $state;
        $activity = $state['activity'] ?? null;
        $global = $this->classification->globalLimits();
        $settings = $this->classification->campaignSettings((int) $account['id']);
        $describe = fn (array $campaign, ?array $row, bool $known): array
            => $this->presentCampaign($campaign, $row, $known, $settings[$campaign['id']] ?? null, $global, $account['currency']);

        $active = [];
        foreach ($campaigns === null ? [] : self::running($campaigns['data']) as $campaign) {
            $known = $insights !== null && in_array($campaign['id'], $insights['data']['campaign_ids'], true);
            $active[] = $describe($campaign, $insights['data']['rows'][$campaign['id']] ?? null, $known);
        }

        $inactive = [];
        $activeIds = array_column($active, 'id');
        foreach ($activity['data']['campaigns'] ?? [] as $campaign) {
            if (CampaignStatus::isRunning($campaign) || in_array((string) $campaign['id'], $activeIds, true)) {
                continue;
            }
            $item = $describe($campaign, $activity['data']['rows'][$campaign['id']] ?? null, true);
            // Regra de inclusão: gasto no período > 0 OU resultados relevantes no período > 0.
            if (($item['spend'] ?? 0) > 0 || ($item['results'] ?? 0) > 0) {
                $inactive[] = $item;
            }
        }

        $times = array_column(array_filter($state), 'fetched_at');
        return [
            'account' => AccountService::present($account),
            'period' => ['since' => $period->since, 'until' => $period->until],
            'has_campaign_data' => $campaigns !== null,
            'has_metrics' => $insights !== null,
            'campaigns' => self::sorted($active),
            // null = não solicitado ou indisponível; [] = nenhuma campanha atende à regra.
            'inactive_campaigns' => $activity === null ? null : self::sorted($inactive),
            'updated_at' => $insights === null ? null : Database::iso(min($times)),
            'stale' => $error !== null && $campaigns !== null && $insights !== null,
            'error' => $error,
            'notice' => $notice,
        ];
    }

    private static function sorted(array $campaigns): array
    {
        usort($campaigns, static fn ($a, $b) => [$b['spend'] ?? -1, $a['name']] <=> [$a['spend'] ?? -1, $b['name']]);
        return $campaigns;
    }

    private function presentCampaign(array $campaign, ?array $row, bool $known, ?array $settings, array $global, string $currency): array
    {
        $metrics = MetricsNormalizer::normalize($campaign, $row, $settings['result_type'] ?? null);
        $custom = $settings['limits'] ?? null;
        // Os limites globais estão em reais; em outra moeda só valem limites próprios da campanha.
        $comparable = $currency === 'BRL' || $custom !== null;
        [$status, $statusLabel] = CampaignStatus::describe($campaign);

        return [
            'id' => (string) $campaign['id'],
            'name' => (string) ($campaign['name'] ?? 'Campanha sem nome'),
            'status' => $status,
            'status_label' => $statusLabel,
            'metrics_known' => $known,
            'classification' => Classifier::classify($comparable ? $metrics['cost_per_result'] : null, $custom ?? $global),
            'currency_not_comparable' => !$comparable,
            'limits' => $custom ?? $global,
            'custom_limits' => $custom !== null,
            'custom_result_type' => $settings['result_type'] ?? null,
            'metrics' => (object) MetricCatalog::values($campaign, $row, $metrics, $statusLabel, $currency),
            'metric_notes' => (object) MetricCatalog::notes($campaign, $metrics),
        ] + $metrics;
    }

    /** Campanhas conhecidas (em cache) ou já personalizadas, para a tela de configurações. */
    public function campaignLimits(): array
    {
        $global = $this->classification->globalLimits();
        $list = [];
        foreach ($this->accounts->all() as $account) {
            $id = (int) $account['id'];
            $settings = $this->classification->campaignSettings($id);
            $names = array_map(static fn ($item) => $item['campaign_name'], $settings);
            $cached = $this->cache->get($id, self::campaignsKey());
            $activeIds = [];
            foreach ($cached === null ? [] : self::running($cached['data']) as $campaign) {
                $names[$campaign['id']] = (string) ($campaign['name'] ?? '');
                $activeIds[$campaign['id']] = true;
            }
            foreach ($names as $campaignId => $name) {
                $custom = $settings[$campaignId]['limits'] ?? null;
                $type = $settings[$campaignId]['result_type'] ?? null;
                $list[] = [
                    'account_id' => $id,
                    'account_name' => $account['name'],
                    'currency' => $account['currency'],
                    'id' => (string) $campaignId,
                    'name' => $name,
                    'active' => isset($activeIds[$campaignId]),
                    'limits' => $custom ?? $global,
                    'custom_limits' => $custom !== null,
                    'custom_result_type' => $type,
                    'available_results' => $type === null ? [] : [ResultTypes::describe($type)],
                ];
            }
        }
        return $list;
    }

    /** @param array<string,mixed> $input */
    public function saveCampaign(array $input): void
    {
        $account = $this->accounts->find((int) ($input['account_id'] ?? 0));
        $campaignId = is_string($input['campaign_id'] ?? null) ? $input['campaign_id'] : '';
        $known = $this->classification->campaignSettings((int) $account['id'])[$campaignId]['campaign_name'] ?? null;
        $cached = $this->cache->get((int) $account['id'], self::campaignsKey())['data'] ?? [];
        $known = self::nameIn($cached, $campaignId) ?? $known;
        if ($known === null) {
            foreach ($this->cache->recent('insights:inactive', 50, (int) $account['id']) as $activity) {
                $known = $known ?? self::nameIn($activity['campaigns'], $campaignId);
            }
        }
        if ($known === null) {
            throw new UserError('Campanha não encontrada nesta conta. Atualize os dados e tente novamente.', 404, 'not_found');
        }
        $type = $input['result_type'] ?? null;
        $type = is_string($type) && $type !== '' ? $type : null;
        if ($type !== null && !ResultTypes::isValidKey($type)) {
            throw new UserError('Tipo de resultado inválido.', 422, 'invalid', ['result_type' => 'Escolha um tipo da lista.']);
        }
        $limits = !empty($input['custom_limits']) ? Classifier::validate($input) : null;
        $this->classification->saveCampaign((int) $account['id'], $campaignId, $known, $limits, $type);
    }

    private static function nameIn(array $campaigns, string $id): ?string
    {
        foreach ($campaigns as $campaign) {
            if ((string) $campaign['id'] === $id) {
                return (string) ($campaign['name'] ?? '');
            }
        }
        return null;
    }
}
