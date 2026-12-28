<?php

declare(strict_types=1);

namespace Wemart\Painel\Meta;

use Wemart\Painel\Metrics\MetricCatalog;
use Wemart\Painel\Support\Config;

/**
 * Único lugar que define a versão, os endpoints e os campos de campanha usados na Meta Marketing API.
 * Os campos de métricas vêm de MetricCatalog.
 * Ao migrar de versão, altere VERSION e confira o changelog:
 * https://developers.facebook.com/docs/marketing-api/marketing-api-changelog
 */
final class MetaApi
{
    public const VERSION = 'v27.0';
    private const BASE_URL = 'https://graph.facebook.com';

    public const ME = 'me';
    public const PERMISSIONS = 'me/permissions';
    public const DEBUG_TOKEN = 'debug_token';

    public const ACCOUNT_FIELDS = 'id,account_id,name,currency,timezone_name,account_status';

    public const ADSET_FIELDS = 'id,status,effective_status,optimization_goal,destination_type,end_time,promoted_object,daily_budget,lifetime_budget';

    public const CAMPAIGN_FIELDS = 'id,name,objective,effective_status,start_time,stop_time,daily_budget,lifetime_budget,'
        . 'adsets.limit(100){' . self::ADSET_FIELDS . '}';

    /** Identifica os campos consultados: mudar o catálogo de métricas invalida o cache antigo. */
    public static function fieldsSignature(): string
    {
        return self::VERSION . '-' . substr(md5(self::CAMPAIGN_FIELDS . implode(',', MetricCatalog::insightFields())), 0, 8);
    }

    public static function account(string $accountId): string
    {
        return 'act_' . $accountId;
    }

    public static function campaigns(string $accountId): string
    {
        return 'act_' . $accountId . '/campaigns';
    }

    public static function insights(string $accountId): string
    {
        return 'act_' . $accountId . '/insights';
    }

    public static function adsets(string $campaignId): string
    {
        return $campaignId . '/adsets';
    }

    /** A URL só pode ser trocada em ambiente de desenvolvimento (servidor simulado dos testes). */
    public static function url(string $path): string
    {
        $base = self::BASE_URL;
        if (Config::isDevelopment()) {
            $base = rtrim((string) Config::get('meta.base_url', self::BASE_URL), '/');
        }
        return $base . '/' . self::VERSION . '/' . ltrim($path, '/');
    }
}
