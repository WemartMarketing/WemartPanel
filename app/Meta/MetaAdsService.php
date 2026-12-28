<?php

declare(strict_types=1);

namespace Wemart\Painel\Meta;

use Wemart\Painel\Metrics\CampaignStatus;
use Wemart\Painel\Metrics\MetricCatalog;

/** Consultas de negócio à Marketing API. */
final class MetaAdsService
{
    private const INSIGHTS_CHUNK = 50;
    private const IDS_CHUNK = 25;
    private const REQUIRED_FIELDS = ['campaign_id', 'spend', 'actions'];

    private MetaClient $client;
    /** @var string[] campos que a Meta recusou nesta requisição */
    private array $rejectedFields = [];

    public function __construct(MetaClient $client)
    {
        $this->client = $client;
    }

    public function suggestedPause(): int
    {
        return $this->client->suggestedPause();
    }

    /**
     * Confirma, nesta ordem: token válido, permissão de leitura, acesso à conta e leitura real de campanhas e métricas.
     *
     * @return array{name:string,currency:string,timezone_name:string,token_expires_at:?int}
     */
    public function verifyConnection(string $accountId, string $token): array
    {
        $this->client->get(MetaApi::ME, ['fields' => 'id'], $token);
        $this->assertReadPermission($token);

        $account = $this->client->get(MetaApi::account($accountId), ['fields' => MetaApi::ACCOUNT_FIELDS], $token);
        $returnedId = preg_replace('/^act_/', '', (string) ($account['account_id'] ?? $account['id'] ?? ''));
        if ($returnedId !== $accountId) {
            throw new MetaApiException('permission', 'A Meta não confirmou o acesso a esta conta de anúncios. Confira o ID informado.', 'account_mismatch');
        }

        // Prova real de leitura: ler os dados da conta não garante acesso às campanhas e aos insights.
        $this->client->get(MetaApi::campaigns($accountId), ['fields' => 'id', 'limit' => 1], $token);
        $this->client->get(MetaApi::insights($accountId), ['fields' => 'spend', 'date_preset' => 'yesterday', 'limit' => 1], $token);

        return [
            'name' => (string) ($account['name'] ?? ''),
            'currency' => (string) ($account['currency'] ?? 'BRL'),
            'timezone_name' => (string) ($account['timezone_name'] ?? 'America/Sao_Paulo'),
            'token_expires_at' => $this->tokenExpiration($token),
        ];
    }

    private function assertReadPermission(string $token): void
    {
        try {
            $permissions = $this->client->getAll(MetaApi::PERMISSIONS, [], $token);
        } catch (MetaApiException $e) {
            if ($e->category === 'auth') {
                throw $e;
            }
            return; // Alguns tipos de token não expõem este endpoint; a leitura real da conta decide.
        }
        if ($permissions === []) {
            return;
        }
        foreach ($permissions as $permission) {
            if (($permission['status'] ?? '') === 'granted' && in_array($permission['permission'] ?? '', ['ads_read', 'ads_management'], true)) {
                return;
            }
        }
        throw new MetaApiException('permission', 'O token é válido, mas não tem a permissão ads_read. Gere outro token marcando essa permissão.', 'missing_ads_read');
    }

    /** Validade do token, quando a Meta permite consultá-la com o próprio token. */
    private function tokenExpiration(string $token): ?int
    {
        try {
            $response = $this->client->get(MetaApi::DEBUG_TOKEN, ['input_token' => $token], $token);
        } catch (MetaApiException $e) {
            return null;
        }
        $data = (array) ($response['data'] ?? []);
        $dates = array_filter([(int) ($data['expires_at'] ?? 0), (int) ($data['data_access_expires_at'] ?? 0)]);
        return $dates === [] ? null : min($dates);
    }

    /**
     * Campanhas com effective_status ACTIVE, já com os conjuntos necessários para identificar o resultado.
     *
     * @return array<int,array<string,mixed>>
     */
    public function campaigns(string $accountId, string $token, array $statuses = ['ACTIVE']): array
    {
        $campaigns = $this->client->getAll(MetaApi::campaigns($accountId), [
            'fields' => MetaApi::CAMPAIGN_FIELDS,
            'effective_status' => $statuses,
        ], $token, 50);

        return array_map(fn (array $campaign) => $this->withAdsets($campaign, $token), $campaigns);
    }

    /**
     * Situação atual e configuração de campanhas específicas, inclusive arquivadas ou excluídas.
     *
     * @param string[] $ids
     * @return array<int,array<string,mixed>>
     */
    public function campaignsByIds(array $ids, string $token): array
    {
        $campaigns = [];
        foreach (array_chunk($ids, self::IDS_CHUNK) as $chunk) {
            foreach ($this->client->get('', ['ids' => implode(',', $chunk), 'fields' => MetaApi::CAMPAIGN_FIELDS], $token) as $campaign) {
                if (is_array($campaign) && isset($campaign['id'])) {
                    $campaigns[] = $this->withAdsets($campaign, $token);
                }
            }
        }
        return $campaigns;
    }

    /** Troca a página de conjuntos embutida na campanha pela lista completa. */
    private function withAdsets(array $campaign, string $token): array
    {
        $adsets = (array) ($campaign['adsets']['data'] ?? []);
        if (isset($campaign['adsets']['paging']['next'])) {
            $adsets = $this->client->getAll(MetaApi::adsets((string) $campaign['id']), ['fields' => MetaApi::ADSET_FIELDS], $token);
        }
        $campaign['adsets'] = $adsets;
        return $campaign;
    }

    /**
     * Métricas por campanha. As datas são interpretadas pela Meta no fuso da própria conta.
     *
     * @param string[] $campaignIds
     * @return array<string,array<string,mixed>> indexado pelo ID da campanha
     */
    public function insights(string $accountId, string $token, array $campaignIds, string $since, string $until): array
    {
        $rows = [];
        foreach (array_chunk($campaignIds, self::INSIGHTS_CHUNK) as $chunk) {
            $rows += $this->insightRows($accountId, $token, ['field' => 'campaign.id', 'operator' => 'IN', 'value' => array_values($chunk)], $since, $until);
        }
        return $rows;
    }

    /**
     * Métricas de todas as campanhas com atividade no período, em qualquer status.
     * Sem o filtro explícito, a Meta omite as arquivadas e excluídas.
     *
     * @return array<string,array<string,mixed>> indexado pelo ID da campanha
     */
    public function activity(string $accountId, string $token, string $since, string $until): array
    {
        return $this->insightRows($accountId, $token, ['field' => 'campaign.effective_status', 'operator' => 'IN', 'value' => CampaignStatus::ALL], $since, $until);
    }

    /** @return array<string,array<string,mixed>> */
    private function insightRows(string $accountId, string $token, array $filter, string $since, string $until): array
    {
        $fields = array_diff(MetricCatalog::insightFields(), $this->rejectedFields);
        // A Meta restringe métricas de alcance (únicas) em períodos com mais de 13 meses.
        if (strtotime($since . ' UTC') < strtotime('-13 months')) {
            $fields = array_diff($fields, ['reach', 'frequency']);
        }
        while (true) {
            try {
                $items = $this->client->getAll(MetaApi::insights($accountId), [
                    'level' => 'campaign',
                    'fields' => implode(',', $fields),
                    'time_range' => ['since' => $since, 'until' => $until],
                    'filtering' => [$filter],
                    // Mesma atribuição configurada no conjunto de anúncios (igual ao Gerenciador de Anúncios).
                    'use_unified_attribution_setting' => 'true',
                ], $token);
                break;
            } catch (MetaApiException $e) {
                // Um campo recusado não pode derrubar a consulta: ele sai e a métrica aparece como "N/A".
                $rejected = $e->category === 'invalid' && strncmp($e->metaCode, '100', 3) === 0
                    ? array_filter(array_diff($fields, self::REQUIRED_FIELDS), static fn (string $field): bool => preg_match('/\b' . $field . '\b/', $e->detail) === 1)
                    : [];
                if ($rejected === []) {
                    throw $e;
                }
                $this->rejectedFields = array_merge($this->rejectedFields, $rejected);
                $fields = array_diff($fields, $rejected);
            }
        }
        $rows = [];
        foreach ($items as $row) {
            $rows[(string) $row['campaign_id']] = $row;
        }
        return $rows;
    }
}
