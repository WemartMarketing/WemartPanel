<?php

declare(strict_types=1);

namespace Wemart\Painel\Metrics;

/**
 * Catálogo central das métricas exibidas nas campanhas.
 *
 * Para adicionar uma métrica, basta incluir uma linha em DEFINITIONS (ou um tipo em ResultTypes,
 * no caso de ações): a consulta à Meta, a tela "Personalizar painel" e a tabela são montadas daqui.
 *
 * Formato: id => [grupo, rótulo, unidade, origem, descrição, limitação]
 * Origens:
 *   field:X        campo numérico do endpoint de insights
 *   list:X         campo de insights em lista (AdsActionStats); usa o primeiro valor
 *   action:X       tipo X de ResultTypes, lido em "actions" sem somar ações equivalentes
 *   value:X        o mesmo, em "action_values" (valor monetário)
 *   result:X       resultado normalizado da campanha (results, cost_per_result)
 *   campaign:X     dado de configuração da campanha, independente do período
 */
final class MetricCatalog
{
    /** Ordem e seleção iniciais do painel. */
    public const DEFAULTS = ['results', 'cost_per_result', 'cpm', 'cpc', 'ctr', 'spend', 'budget'];

    public const DYNAMIC_PREFIX = 'action:';

    private const GROUPS = [
        'results' => 'Resultados e conversões',
        'delivery' => 'Entrega e alcance',
        'traffic' => 'Cliques e tráfego',
        'video' => 'Vídeo',
        'engagement' => 'Engajamento',
        'setup' => 'Orçamento e configuração',
        'other' => 'Outras ações registradas nas suas contas',
    ];

    private const LIMIT_ACTION = 'Só aparece quando a Meta registra o evento na campanha.';
    private const LIMIT_VIDEO = 'Só para anúncios com vídeo.';
    private const LIMIT_REACH = 'A Meta não fornece em períodos iniciados há mais de 13 meses.';
    private const LIMIT_CONFIG = 'Valor atual da configuração, não do período selecionado.';

    private const DEFINITIONS = [
        'results' => ['results', 'Resultados', 'number', 'result:results', 'Conversões do tipo que a campanha busca.', 'O tipo varia por campanha; tipos diferentes não são somados.'],
        'cost_per_result' => ['results', 'Custo por resultado', 'money', 'result:cost_per_result', 'Valor gasto dividido pelos resultados. Define a cor da campanha.', 'Em alcance e impressões, é o custo por mil.'],

        'cpm' => ['delivery', 'CPM', 'money', 'field:cpm', 'Custo por mil impressões.', ''],
        'spend' => ['delivery', 'Valor gasto', 'money', 'field:spend', 'Investimento no período selecionado.', ''],
        'impressions' => ['delivery', 'Impressões', 'number', 'field:impressions', 'Vezes em que os anúncios foram exibidos.', ''],
        'reach' => ['delivery', 'Alcance', 'number', 'field:reach', 'Contas únicas que viram os anúncios.', self::LIMIT_REACH],
        'frequency' => ['delivery', 'Frequência', 'decimal', 'field:frequency', 'Média de exibições por conta alcançada.', self::LIMIT_REACH],

        'cpc' => ['traffic', 'CPC', 'money', 'field:cost_per_inline_link_click', 'Custo por clique no link.', ''],
        'ctr' => ['traffic', 'CTR', 'percent', 'field:inline_link_click_ctr', 'Cliques no link divididos pelas impressões.', ''],
        'link_clicks' => ['traffic', 'Cliques no link', 'number', 'field:inline_link_clicks', 'Cliques em links do anúncio, dentro ou fora da Meta.', ''],
        'outbound_clicks' => ['traffic', 'Cliques de saída', 'number', 'list:outbound_clicks', 'Cliques que levaram para fora dos apps da Meta.', self::LIMIT_ACTION],
        'landing_page_view' => ['traffic', 'Visualizações da página de destino', 'number', 'action:landing_page_view', 'Vezes em que a página de destino carregou após o clique.', 'Depende do pixel instalado no site.'],
        'clicks' => ['traffic', 'Cliques (todos)', 'number', 'field:clicks', 'Todos os cliques no anúncio, incluindo perfil, curtidas e "ver mais".', ''],
        'cpc_all' => ['traffic', 'CPC (todos os cliques)', 'money', 'field:cpc', 'Custo por clique, considerando todos os cliques.', ''],
        'ctr_all' => ['traffic', 'CTR (todos os cliques)', 'percent', 'field:ctr', 'Todos os cliques divididos pelas impressões.', ''],

        'purchase_value' => ['results', 'Valor de compras', 'money', 'value:purchase', 'Soma do valor das compras atribuídas.', 'Depende do envio de valor pelo pixel ou API de Conversões.'],
        'purchase_roas' => ['results', 'ROAS de compras', 'multiplier', 'list:purchase_roas', 'Valor de compras dividido pelo valor gasto.', 'Depende do envio de valor pelo pixel ou API de Conversões.'],

        'video_plays' => ['video', 'Reproduções de vídeo', 'number', 'list:video_play_actions', 'Vezes em que o vídeo começou a tocar.', self::LIMIT_VIDEO],
        'video_view' => ['video', 'Visualizações de 3 segundos', 'number', 'action:video_view', 'Vídeo assistido por pelo menos 3 segundos.', self::LIMIT_VIDEO],
        'thruplay' => ['video', 'ThruPlays', 'number', 'list:video_thruplay_watched_actions', 'Vídeo assistido por 15 segundos ou até o fim.', self::LIMIT_VIDEO],
        'video_p25' => ['video', 'Vídeo até 25%', 'number', 'list:video_p25_watched_actions', 'Reproduções que chegaram a 25% do vídeo.', self::LIMIT_VIDEO],
        'video_p50' => ['video', 'Vídeo até 50%', 'number', 'list:video_p50_watched_actions', 'Reproduções que chegaram a 50% do vídeo.', self::LIMIT_VIDEO],
        'video_p75' => ['video', 'Vídeo até 75%', 'number', 'list:video_p75_watched_actions', 'Reproduções que chegaram a 75% do vídeo.', self::LIMIT_VIDEO],
        'video_p95' => ['video', 'Vídeo até 95%', 'number', 'list:video_p95_watched_actions', 'Reproduções que chegaram a 95% do vídeo.', self::LIMIT_VIDEO],
        'video_p100' => ['video', 'Vídeo até 100%', 'number', 'list:video_p100_watched_actions', 'Reproduções que chegaram ao fim do vídeo.', self::LIMIT_VIDEO],

        'post_engagement' => ['engagement', 'Engajamento com publicações', 'number', 'action:post_engagement', 'Todas as interações com os anúncios.', self::LIMIT_ACTION],
        'post_reaction' => ['engagement', 'Reações', 'number', 'action:post_reaction', 'Curtidas e demais reações.', self::LIMIT_ACTION],
        'comment' => ['engagement', 'Comentários', 'number', 'action:comment', 'Comentários nos anúncios.', self::LIMIT_ACTION],
        'post_share' => ['engagement', 'Compartilhamentos', 'number', 'action:post_share', 'Compartilhamentos dos anúncios.', self::LIMIT_ACTION],
        'post_save' => ['engagement', 'Salvamentos', 'number', 'action:post_save', 'Vezes em que o anúncio foi salvo.', self::LIMIT_ACTION],
        'page_like' => ['engagement', 'Curtidas na página', 'number', 'action:page_like', 'Novas curtidas na página do Facebook.', self::LIMIT_ACTION],

        'budget' => ['setup', 'Orçamento', 'money', 'campaign:budget', 'Orçamento diário ou vitalício em vigor. Não é o valor gasto.', self::LIMIT_CONFIG],
        'daily_budget' => ['setup', 'Orçamento diário', 'money', 'campaign:daily_budget', 'Limite médio de gasto por dia.', self::LIMIT_CONFIG],
        'lifetime_budget' => ['setup', 'Orçamento vitalício', 'money', 'campaign:lifetime_budget', 'Limite de gasto para toda a duração.', self::LIMIT_CONFIG],
        'budget_type' => ['setup', 'Tipo de orçamento', 'text', 'campaign:budget_type', 'Diário ou vitalício, na campanha ou nos conjuntos.', self::LIMIT_CONFIG],
        'objective' => ['setup', 'Objetivo', 'text', 'campaign:objective', 'Objetivo escolhido na criação da campanha.', ''],
        'status' => ['setup', 'Status', 'text', 'campaign:status', 'Situação atual da campanha.', 'Situação de agora, não do período selecionado.'],
        'start_date' => ['setup', 'Data de início', 'date', 'campaign:start_date', 'Início programado, no fuso da conta.', ''],
        'end_date' => ['setup', 'Data de término', 'date', 'campaign:end_date', 'Término programado, no fuso da conta.', 'Vazia quando a campanha não tem data final.'],
    ];

    /** Sem gasto não há custo a exibir. */
    private const COSTS = ['cpm', 'cpc', 'cpc_all'];

    /** Regras usadas só quando a Meta não devolve o campo pronto. */
    private const CALCULATIONS = [
        'cpm' => ['spend', 'impressions', 1000],
        'cpc' => ['spend', 'link_clicks', 1],
        'ctr' => ['link_clicks', 'impressions', 100],
        'cpc_all' => ['spend', 'clicks', 1],
        'ctr_all' => ['clicks', 'impressions', 100],
        'frequency' => ['impressions', 'reach', 1],
    ];

    private const OBJECTIVES = [
        'OUTCOME_LEADS' => 'Leads', 'OUTCOME_SALES' => 'Vendas', 'OUTCOME_TRAFFIC' => 'Tráfego', 'OUTCOME_ENGAGEMENT' => 'Engajamento',
        'OUTCOME_AWARENESS' => 'Reconhecimento', 'OUTCOME_APP_PROMOTION' => 'Promoção do app', 'LEAD_GENERATION' => 'Geração de cadastros',
        'CONVERSIONS' => 'Conversões', 'LINK_CLICKS' => 'Tráfego', 'MESSAGES' => 'Mensagens', 'POST_ENGAGEMENT' => 'Engajamento',
        'PAGE_LIKES' => 'Curtidas na página', 'EVENT_RESPONSES' => 'Participações no evento', 'VIDEO_VIEWS' => 'Visualizações do vídeo',
        'REACH' => 'Alcance', 'BRAND_AWARENESS' => 'Reconhecimento da marca', 'PRODUCT_CATALOG_SALES' => 'Vendas do catálogo',
        'APP_INSTALLS' => 'Instalações do app', 'STORE_VISITS' => 'Visitas ao estabelecimento', 'LOCAL_AWARENESS' => 'Reconhecimento local',
        'OFFER_CLAIMS' => 'Ofertas',
    ];

    /** Moedas sem centavos: a Meta informa o orçamento na própria unidade. */
    private const NO_CENTS = ['CLP', 'COP', 'CRC', 'HUF', 'ISK', 'IDR', 'JPY', 'KRW', 'PYG', 'TWD', 'VND'];

    /** @var array<string,array<string,mixed>>|null */
    private static ?array $all = null;

    /** @return array<string,array<string,mixed>> */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }
        $rows = self::DEFINITIONS;
        // Todos os tipos de conversão de ResultTypes também são métricas.
        foreach (ResultTypes::conversionKeys() as $key) {
            if (!isset($rows[$key]) && $key !== 'link_click') {
                $rows[$key] = ['results', ResultTypes::describe($key)['label'], 'number', 'action:' . $key, 'Total atribuído à campanha, seja qual for o objetivo.', ''];
            }
        }
        $all = [];
        foreach (array_keys(self::GROUPS) as $group) {
            foreach ($rows as $id => $row) {
                if ($row[0] === $group) {
                    $all[$id] = self::entry($id, $row);
                }
            }
        }
        return self::$all = $all;
    }

    /** @return array<string,mixed>|null */
    public static function find(string $id): ?array
    {
        $known = self::all()[$id] ?? null;
        if ($known !== null) {
            return $known;
        }
        // Ação que não está no catálogo, como uma conversão personalizada da conta.
        if (preg_match('/^action:([a-z][a-z0-9_.]{1,150})$/', $id, $match) === 1
            && ResultTypes::fromAction($match[1]) === $match[1] && !in_array($match[1], ResultTypes::conversionKeys(), true)) {
            $label = preg_replace('/^Outro evento: /', '', ResultTypes::describe($match[1])['label']);
            return self::entry($id, ['other', mb_strtoupper(mb_substr($label, 0, 1)) . mb_substr($label, 1), 'number', $id, 'Ação informada pela Meta: ' . $match[1] . '.', self::LIMIT_ACTION]);
        }
        return null;
    }

    /** @param array<int,string> $row */
    private static function entry(string $id, array $row): array
    {
        [$group, $label, $unit, $source, $description, $limitation] = $row;
        $setup = strncmp($source, 'campaign:', 9) === 0;
        return [
            'id' => $id,
            'label' => $label,
            'description' => $description,
            'limitation' => $limitation,
            'group' => self::GROUPS[$group],
            'unit' => $unit,
            'source' => $source,
            'calculation' => isset(self::CALCULATIONS[$id]) ? sprintf('%s ÷ %s × %d', ...self::CALCULATIONS[$id]) : null,
            'levels' => $setup && $id !== 'status' ? ['campaign'] : ['campaign', 'adset', 'ad'],
            'default' => in_array($id, self::DEFAULTS, true),
        ];
    }

    /** Campos de insights necessários para o catálogo inteiro: uma única consulta atende a qualquer seleção. */
    public static function insightFields(): array
    {
        $fields = ['campaign_id', 'campaign_name', 'actions', 'action_values', 'cost_per_action_type', 'results', 'cost_per_result', 'cost_per_thruplay'];
        foreach (self::all() as $metric) {
            [$kind, $name] = explode(':', $metric['source'], 2);
            if ($kind === 'field' || $kind === 'list') {
                $fields[] = $name;
            }
        }
        return array_values(array_unique($fields));
    }

    /**
     * Valores de uma campanha. Só inclui o que a Meta informou: métrica ausente significa "sem dado", nunca zero.
     *
     * @param array<string,mixed> $campaign
     * @param array<string,mixed>|null $row linha de insights do período
     * @param array<string,mixed> $normalized saída de MetricsNormalizer
     * @return array<string,float|string>
     */
    public static function values(array $campaign, ?array $row, array $normalized, string $statusLabel, string $currency): array
    {
        $setup = self::setup($campaign, $statusLabel, $currency);
        $values = [];
        foreach (self::all() as $id => $metric) {
            [$kind, $name] = explode(':', $metric['source'], 2);
            $values[$id] = match ($kind) {
                'field' => self::number($row[$name] ?? null),
                'list' => self::number($row[$name][0]['value'] ?? null),
                'action' => self::action($row['actions'] ?? null, $name),
                'value' => self::action($row['action_values'] ?? null, $name),
                'result' => $normalized[$name],
                default => $setup[$name] ?? null,
            };
        }
        if (($values['spend'] ?? 0) <= 0) {
            $values = array_merge($values, array_fill_keys(self::COSTS, null));
        }
        foreach (self::CALCULATIONS as $id => [$part, $total, $factor]) {
            if ($values[$id] === null && ($part !== 'spend' || ($values['spend'] ?? 0) > 0) && isset($values[$part], $values[$total]) && $values[$total] > 0) {
                $values[$id] = $values[$part] / $values[$total] * $factor;
            }
        }
        foreach (is_array($row['actions'] ?? null) ? $row['actions'] : [] as $action) {
            $type = (string) ($action['action_type'] ?? '');
            if (self::isDynamic($type)) {
                $values[self::DYNAMIC_PREFIX . $type] = self::number($action['value'] ?? null);
            }
        }
        return array_filter($values, static fn ($value): bool => $value !== null);
    }

    public static function isDynamic(string $actionType): bool
    {
        return self::find(self::DYNAMIC_PREFIX . $actionType) !== null;
    }

    /** Complementos curtos exibidos abaixo do valor. */
    public static function notes(array $campaign, array $normalized): array
    {
        $notes = [];
        if ($normalized['result_type'] !== null) {
            $notes['results'] = $normalized['result_type']['label'];
            if ($normalized['result_type']['per_mille'] && $normalized['cost_per_result'] !== null) {
                $notes['cost_per_result'] = 'por mil';
            }
        }
        $budget = self::budget($campaign);
        if ($budget['label'] !== null) {
            $notes['budget'] = $budget['label'];
        }
        return $notes;
    }

    private static function setup(array $campaign, string $statusLabel, string $currency): array
    {
        $budget = self::budget($campaign);
        $offset = in_array($currency, self::NO_CENTS, true) ? 1 : 100;
        $amount = $budget['amount'] === null ? null : $budget['amount'] / $offset;
        $objective = (string) ($campaign['objective'] ?? '');
        return [
            'budget' => $amount,
            'daily_budget' => $budget['type'] === 'daily' ? $amount : null,
            'lifetime_budget' => $budget['type'] === 'lifetime' ? $amount : null,
            'budget_type' => $budget['label'],
            'objective' => $objective === '' ? null : (self::OBJECTIVES[$objective] ?? $objective),
            'status' => $statusLabel,
            'start_date' => self::date($campaign['start_time'] ?? null),
            'end_date' => self::date($campaign['stop_time'] ?? null),
        ];
    }

    /**
     * Orçamento da campanha ou, quando ele fica nos conjuntos, a soma dos conjuntos ligados.
     * Diário e vitalício nunca são somados entre si.
     *
     * @return array{amount:?float,type:?string,label:?string}
     */
    private static function budget(array $campaign): array
    {
        $names = ['daily' => 'Diário', 'lifetime' => 'Vitalício'];
        foreach ($names as $type => $name) {
            $amount = self::number($campaign[$type . '_budget'] ?? null);
            if ($amount !== null && $amount > 0) {
                return ['amount' => $amount, 'type' => $type, 'label' => $name];
            }
        }
        $totals = [];
        foreach ((array) ($campaign['adsets'] ?? []) as $adset) {
            if (($adset['status'] ?? '') !== 'ACTIVE') {
                continue;
            }
            foreach (array_keys($names) as $type) {
                $amount = self::number($adset[$type . '_budget'] ?? null);
                if ($amount !== null && $amount > 0) {
                    $totals[$type] = ($totals[$type] ?? 0) + $amount;
                }
            }
        }
        if (count($totals) === 1) {
            $type = (string) array_key_first($totals);
            return ['amount' => $totals[$type], 'type' => $type, 'label' => $names[$type] . ', nos conjuntos'];
        }
        return ['amount' => null, 'type' => null, 'label' => ($campaign['adsets'] ?? []) === [] ? null : (count($totals) > 1 ? 'Diário e vitalício, nos conjuntos' : 'Nos conjuntos')];
    }

    private static function action(mixed $list, string $type): ?float
    {
        $values = [];
        foreach (is_array($list) ? $list : [] as $item) {
            $values[(string) ($item['action_type'] ?? '')] = self::number($item['value'] ?? null);
        }
        foreach (ResultTypes::actions($type) as $action) {
            if (isset($values[$action])) {
                return $values[$action];
            }
        }
        return null;
    }

    /** A Meta devolve a data já no fuso da conta: basta o trecho AAAA-MM-DD. */
    private static function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(\d{4}-\d{2}-\d{2})/', $value, $match) === 1 && $match[1] > '1970-01-01' ? $match[1] : null;
    }

    private static function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
