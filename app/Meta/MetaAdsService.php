<?php

declare(strict_types=1);

namespace Wemart\Painel\Meta;

/** Consultas de negócio à Marketing API. */
final class MetaAdsService
{
    private const INSIGHTS_CHUNK = 50;

    private MetaClient $client;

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

        foreach ($campaigns as &$campaign) {
            $adsets = (array) ($campaign['adsets']['data'] ?? []);
            if (isset($campaign['adsets']['paging']['next'])) {
                $adsets = $this->client->getAll(MetaApi::adsets((string) $campaign['id']), [
                    'fields' => 'id,effective_status,optimization_goal,destination_type,end_time,promoted_object',
                ], $token);
            }
            $campaign['adsets'] = $adsets;
        }
        unset($campaign);
        return $campaigns;
    }

    /**
     * Métricas por campanha. As datas são interpretadas pela Meta no fuso da própria conta.
     *
     * @param string[] $campaignIds
     * @return array<string,array<string,mixed>> indexado pelo ID da campanha
     */
    public function insights(string $accountId, string $token, array $campaignIds, string $since, string $until): array
    {
        $fields = MetaApi::INSIGHT_FIELDS;
        // A Meta restringe métricas de alcance (únicas) em períodos com mais de 13 meses.
        if (strtotime($since . ' UTC') < strtotime('-13 months')) {
            $fields = array_values(array_diff($fields, ['reach']));
        }

        $rows = [];
        foreach (array_chunk($campaignIds, self::INSIGHTS_CHUNK) as $chunk) {
            foreach ($this->insightsPage($accountId, $token, $chunk, $since, $until, $fields) as $row) {
                $rows[(string) $row['campaign_id']] = $row;
            }
        }
        return $rows;
    }

    /** @return array<int,array<string,mixed>> */
    private function insightsPage(string $accountId, string $token, array $ids, string $since, string $until, array &$fields): array
    {
        $params = [
            'level' => 'campaign',
            'fields' => implode(',', $fields),
            'time_range' => ['since' => $since, 'until' => $until],
            'filtering' => [['field' => 'campaign.id', 'operator' => 'IN', 'value' => array_values($ids)]],
            // Mesma atribuição configurada no conjunto de anúncios (igual ao Gerenciador de Anúncios).
            'use_unified_attribution_setting' => 'true',
        ];
        try {
            return $this->client->getAll(MetaApi::insights($accountId), $params, $token);
        } catch (MetaApiException $e) {
            // Contas sem o campo oficial "results" usam a interpretação de "actions".
            $rejected = $e->category === 'invalid' && strncmp($e->metaCode, '100', 3) === 0 && preg_match('/\b(cost_per_result|results)\b/', $e->detail) === 1;
            if (!$rejected || !in_array('results', $fields, true)) {
                throw $e;
            }
            $fields = array_values(array_diff($fields, ['results', 'cost_per_result']));
            $params['fields'] = implode(',', $fields);
            return $this->client->getAll(MetaApi::insights($accountId), $params, $token);
        }
    }
}
