<?php

declare(strict_types=1);

namespace Wemart\Painel\Service;

use DateTimeImmutable;
use Exception;
use Wemart\Painel\Meta\MetaAdsService;
use Wemart\Painel\Meta\MetaApi;
use Wemart\Painel\Meta\MetaApiException;
use Wemart\Painel\Metrics\Classifier;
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

    /** @return array<string,mixed> */
    public function load(int $accountId, string $preset, ?string $since, ?string $until, bool $force): array
    {
        $account = $this->accounts->find($accountId);
        $period = Period::resolve($preset, $since, $until, $account['timezone_name']);

        [$campaigns, $insights] = $this->cached($accountId, $period);
        $error = null;
        $notice = null;

        if ($force && $campaigns !== null && $insights !== null && max($campaigns['age'], $insights['age']) < (int) Config::get('cache.min_refresh_interval', 60)) {
            $notice = 'Esta conta acabou de ser atualizada. Aguarde um minuto para consultar a Meta de novo.';
        } elseif ($force || !$this->isFresh($campaigns, $insights, $period)) {
            [$campaigns, $insights, $error] = $this->refresh($account, $period, $force);
            $account = $this->accounts->find($accountId);
        }

        return $this->present($account, $period, $campaigns, $insights, $error, $notice);
    }

    /** @return array{0:?array,1:?array} */
    private function cached(int $accountId, Period $period): array
    {
        return [$this->cache->get($accountId, self::campaignsKey()), $this->cache->get($accountId, self::insightsKey($period))];
    }

    private static function campaignsKey(): string
    {
        return MetaApi::VERSION . ':campaigns:active';
    }

    private static function insightsKey(Period $period): string
    {
        return MetaApi::VERSION . ':insights:active:' . $period->since . ':' . $period->until;
    }

    private function isFresh(?array $campaigns, ?array $insights, Period $period): bool
    {
        return $this->campaignsFresh($campaigns) && $this->insightsFresh($insights, $period, $campaigns);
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

    /** @return array{0:?array,1:?array,2:?array} campanhas, insights, erro */
    private function refresh(array $account, Period $period, bool $force): array
    {
        $id = (int) $account['id'];
        $waiting = $account['retry_after'] !== null && strtotime($account['retry_after'] . ' UTC') > time();
        // Uma atualização manual pode ignorar a pausa curta após erros, mas nunca o limite imposto pela Meta.
        if ($waiting && ($account['status'] === 'rate_limited' || !$force)) {
            [$campaigns, $insights] = $this->cached($id, $period);
            // Sem last_error, a conta está saudável e em pausa preventiva por uso alto da API.
            $message = $account['last_error'] ?? 'O uso da API da Meta está perto do limite. O painel volta a consultar em alguns minutos.';
            $category = $account['status'] === 'connected' ? 'rate_limited' : $account['status'];
            return [$campaigns, $insights, ['status' => $category, 'message' => $message]];
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }
        $started = time();
        if (!$this->cache->lock($id, self::LOCK_WAIT)) {
            [$campaigns, $insights] = $this->cached($id, $period);
            return [$campaigns, $insights, ['status' => 'error', 'message' => 'Outra atualização desta conta ainda está em andamento.']];
        }
        try {
            [$campaigns, $insights] = $this->cached($id, $period);
            $updatedMeanwhile = static fn (?array $entry): bool => $entry !== null && strtotime($entry['fetched_at'] . ' UTC') >= $started;
            if ($this->isFresh($campaigns, $insights, $period) && (!$force || ($updatedMeanwhile($campaigns) && $updatedMeanwhile($insights)))) {
                return [$campaigns, $insights, null];
            }
            return $this->fetch($account, $period, $force, $campaigns, $insights);
        } finally {
            $this->cache->unlock($id);
        }
    }

    private function fetch(array $account, Period $period, bool $force, ?array $campaigns, ?array $insights): array
    {
        $id = (int) $account['id'];
        try {
            $token = $this->accountService->tokenOf($account);
            if ($force || !$this->campaignsFresh($campaigns)) {
                $this->cache->put($id, self::campaignsKey(), $this->meta->campaigns($account['meta_account_id'], $token));
                $campaigns = $this->cache->get($id, self::campaignsKey());
            }
            if ($force || !$this->insightsFresh($insights, $period, $campaigns)) {
                $ids = array_column(self::running($campaigns['data']), 'id');
                $rows = $ids === [] ? [] : $this->meta->insights($account['meta_account_id'], $token, $ids, $period->since, $period->until);
                $this->cache->put($id, self::insightsKey($period), ['campaign_ids' => $ids, 'rows' => $rows]);
                $insights = $this->cache->get($id, self::insightsKey($period));
            }
            $this->accounts->markSynced($id, $this->meta->suggestedPause());
            $this->log->add($id, 'sync', 'info', sprintf('Dados de %s a %s atualizados.', date('d/m/Y', (int) strtotime($period->since)), date('d/m/Y', (int) strtotime($period->until))));
            $this->pruneSometimes();
            return [$campaigns, $insights, null];
        } catch (MetaApiException $e) {
            // Consulta recusada ou grande demais é problema do período, não da conexão da conta.
            if (!in_array($e->category, ['invalid', 'too_much_data'], true)) {
                $this->accounts->markFailed($id, $e->accountStatus(), $e->getMessage(), max(30, $e->retryAfter));
            }
            $this->log->add($id, 'sync', 'error', $e->getMessage() . ' ' . $e->detail, $e->metaCode);
            return [$campaigns, $insights, ['status' => $e->accountStatus(), 'message' => $e->getMessage()]];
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
     * A Meta mantém effective_status=ACTIVE mesmo após a data de término.
     * Campanhas já encerradas pelo calendário não contam como ativas.
     *
     * @param array<int,array<string,mixed>> $campaigns
     * @return array<int,array<string,mixed>>
     */
    public static function running(array $campaigns, ?int $now = null): array
    {
        $now = $now ?? time();
        $ended = static function (mixed $date) use ($now): bool {
            if (!is_string($date) || $date === '') {
                return false;
            }
            try {
                $timestamp = (new DateTimeImmutable($date))->getTimestamp();
            } catch (Exception $e) {
                return false;
            }
            return $timestamp > 0 && $timestamp <= $now; // 0 = sem data de término
        };
        return array_values(array_filter($campaigns, static function (array $campaign) use ($ended): bool {
            if (($campaign['effective_status'] ?? '') !== 'ACTIVE' || $ended($campaign['stop_time'] ?? null)) {
                return false;
            }
            $adsets = (array) ($campaign['adsets'] ?? []);
            foreach ($adsets as $adset) {
                if (!$ended($adset['end_time'] ?? null)) {
                    return true;
                }
            }
            return $adsets === [];
        }));
    }

    private function present(array $account, Period $period, ?array $campaigns, ?array $insights, ?array $error, ?string $notice): array
    {
        $global = $this->classification->globalLimits();
        $settings = $this->classification->campaignSettings((int) $account['id']);
        $rows = [];
        foreach ($campaigns === null ? [] : self::running($campaigns['data']) as $campaign) {
            $rows[] = $this->presentCampaign($campaign, $insights, $settings[$campaign['id']] ?? null, $global, $account['currency'] === 'BRL');
        }
        usort($rows, static fn ($a, $b) => [$b['spend'] ?? -1, $a['name']] <=> [$a['spend'] ?? -1, $b['name']]);

        return [
            'account' => AccountService::present($account),
            'period' => ['since' => $period->since, 'until' => $period->until],
            'has_campaign_data' => $campaigns !== null,
            'has_metrics' => $insights !== null,
            'campaigns' => $rows,
            'updated_at' => $insights === null ? null : Database::iso(min($campaigns['fetched_at'] ?? $insights['fetched_at'], $insights['fetched_at'])),
            'stale' => $error !== null && $campaigns !== null && $insights !== null,
            'error' => $error,
            'notice' => $notice,
        ];
    }

    private function presentCampaign(array $campaign, ?array $insights, ?array $settings, array $global, bool $isBrl): array
    {
        $known = $insights !== null && in_array($campaign['id'], $insights['data']['campaign_ids'], true);
        $metrics = MetricsNormalizer::normalize($campaign, $insights['data']['rows'][$campaign['id']] ?? null, $settings['result_type'] ?? null);
        $custom = $settings['limits'] ?? null;
        // Os limites globais estão em reais; em outra moeda só valem limites próprios da campanha.
        $comparable = $isBrl || $custom !== null;
        $active = array_filter($campaign['adsets'] ?? [], static fn ($adset) => ($adset['effective_status'] ?? '') === 'ACTIVE');

        return [
            'id' => (string) $campaign['id'],
            'name' => (string) ($campaign['name'] ?? 'Campanha sem nome'),
            'status' => $active === [] ? 'active_no_adsets' : 'active',
            'metrics_known' => $known,
            'classification' => Classifier::classify($comparable ? $metrics['cost_per_result'] : null, $custom ?? $global),
            'currency_not_comparable' => !$comparable,
            'limits' => $custom ?? $global,
            'custom_limits' => $custom !== null,
            'custom_result_type' => $settings['result_type'] ?? null,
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
        foreach ($this->cache->get((int) $account['id'], self::campaignsKey())['data'] ?? [] as $campaign) {
            if ((string) $campaign['id'] === $campaignId) {
                $known = (string) ($campaign['name'] ?? '');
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
}
