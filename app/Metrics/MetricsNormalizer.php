<?php

declare(strict_types=1);

namespace Wemart\Painel\Metrics;

/**
 * Camada central que interpreta as respostas da Meta. Ordem para definir o resultado:
 *   1. tipo escolhido pelo usuário para a campanha;
 *   2. campo oficial "results" (o mesmo número da coluna Resultados do Gerenciador);
 *   3. meta de otimização dos conjuntos, lida em "actions".
 */
final class MetricsNormalizer
{
    /**
     * @param array<string,mixed> $campaign campanha com "adsets"
     * @param array<string,mixed>|null $row linha de insights; null = sem veiculação no período
     * @return array<string,mixed>
     */
    public static function normalize(array $campaign, ?array $row, ?string $chosenType = null): array
    {
        [$key, $results, $officialCost, $ambiguous] = self::resolve($campaign, $row, $chosenType);
        $spend = $row === null ? null : self::number($row['spend'] ?? null);

        return [
            'has_delivery' => $row !== null,
            'spend' => $spend,
            'results' => $results,
            'cost_per_result' => self::cost($key, $spend, $results, $officialCost),
            'result_type' => $key === null ? null : ResultTypes::describe($key),
            'result_ambiguous' => $ambiguous,
            'impressions' => self::number($row['impressions'] ?? null),
            'reach' => self::number($row['reach'] ?? null),
            'link_clicks' => self::number($row['inline_link_clicks'] ?? null),
            'clicks' => self::number($row['clicks'] ?? null),
            'available_results' => self::available($row, $key),
        ];
    }

    /** @return array{0:?string,1:?float,2:?float,3:bool} tipo, quantidade, custo oficial, ambíguo */
    private static function resolve(array $campaign, ?array $row, ?string $chosenType): array
    {
        if ($chosenType !== null) {
            [$count, $cost] = self::read($row, $chosenType);
            return [$chosenType, $count, $cost, false];
        }

        $official = self::officialResults($row['results'] ?? null);
        if (count($official) === 1) {
            $indicator = (string) array_key_first($official);
            $costs = self::officialResults($row['cost_per_result'] ?? null);
            return [ResultTypes::fromIndicator($indicator), $official[$indicator] ?? 0.0, $costs[$indicator] ?? null, false];
        }
        if (count($official) > 1) {
            return [null, null, null, true];
        }

        $types = [];
        foreach (self::relevantAdsets((array) ($campaign['adsets'] ?? [])) as $adset) {
            $types[ResultTypes::fromAdset($adset) ?? ''] = true;
        }
        if (count($types) !== 1) {
            return [null, null, null, count($types) > 1];
        }
        $key = (string) array_key_first($types);
        if ($key === '') {
            return [null, null, null, false];
        }
        [$count, $cost] = self::read($row, $key);
        return [$key, $count, $cost, false];
    }

    /** Conjuntos ativos definem o resultado; sem nenhum ativo, considera todos. */
    private static function relevantAdsets(array $adsets): array
    {
        $active = array_filter($adsets, static fn ($adset) => ($adset['effective_status'] ?? '') === 'ACTIVE');
        return $active !== [] ? $active : $adsets;
    }

    /**
     * Formato: [{"indicator":"actions:lead","values":[{"value":"9","attribution_windows":["default"]}]}]
     *
     * @return array<string,?float> indicador => valor (null se a Meta não informou)
     */
    private static function officialResults(mixed $field): array
    {
        $found = [];
        foreach (is_array($field) ? $field : [] as $item) {
            if (!is_array($item) || !is_string($item['indicator'] ?? null) || $item['indicator'] === '') {
                continue;
            }
            $value = null;
            foreach ((array) ($item['values'] ?? []) as $entry) {
                $windows = (array) ($entry['attribution_windows'] ?? ['default']);
                if ($value === null || in_array('default', $windows, true)) {
                    $value = self::number($entry['value'] ?? null);
                }
            }
            $found[$item['indicator']] = $value;
        }
        return $found;
    }

    /** @return array{0:?float,1:?float} quantidade e custo oficial do tipo */
    private static function read(?array $row, string $key): array
    {
        if ($row === null) {
            return [null, null];
        }
        if (ResultTypes::isPerMille($key)) {
            return [self::number($row[$key] ?? null), null];
        }
        if ($key === ResultTypes::THRUPLAY) {
            return [
                self::firstValue($row['video_thruplay_watched_actions'] ?? null) ?? 0.0,
                self::firstValue($row['cost_per_thruplay'] ?? null),
            ];
        }
        $counts = self::byAction($row['actions'] ?? null);
        $costs = self::byAction($row['cost_per_action_type'] ?? null);
        foreach (ResultTypes::actions($key) as $action) {
            if (isset($counts[$action])) {
                return [$counts[$action], $costs[$action] ?? null];
            }
        }
        // Houve veiculação e a Meta não listou a ação: nenhum resultado no período.
        return [0.0, null];
    }

    private static function cost(?string $key, ?float $spend, ?float $results, ?float $official): ?float
    {
        // Sem gasto não existe custo: dividir daria um "R$ 0,00" enganoso.
        if ($spend === null || $spend <= 0) {
            return null;
        }
        if ($key === null || $results === null || $results <= 0) {
            return null;
        }
        if (ResultTypes::isPerMille($key)) {
            return $spend === null ? null : round($spend / $results * 1000, 2);
        }
        if ($official !== null && $official >= 0) {
            return round($official, 2);
        }
        return $spend === null ? null : round($spend / $results, 2);
    }

    /** @return array<int,array{key:string,label:string,per_mille:bool}> opções para o usuário escolher */
    private static function available(?array $row, ?string $current): array
    {
        $keys = $current === null ? [] : [$current => true];
        foreach (array_keys(self::byAction($row['actions'] ?? null)) as $action) {
            $keys[ResultTypes::fromAction((string) $action)] = true;
        }
        foreach ([ResultTypes::REACH, ResultTypes::IMPRESSIONS] as $metric) {
            if (isset($row[$metric])) {
                $keys[$metric] = true;
            }
        }
        if (isset($row['video_thruplay_watched_actions'])) {
            $keys[ResultTypes::THRUPLAY] = true;
        }
        $options = array_map(static fn ($key) => ResultTypes::describe((string) $key), array_keys($keys));
        usort($options, static fn ($a, $b) => [strncmp($a['label'], 'Outro', 5) === 0, $a['label']] <=> [strncmp($b['label'], 'Outro', 5) === 0, $b['label']]);
        return $options;
    }

    /** @return array<string,float> */
    private static function byAction(mixed $list): array
    {
        $values = [];
        foreach (is_array($list) ? $list : [] as $item) {
            $value = self::number($item['value'] ?? null);
            if (isset($item['action_type']) && $value !== null) {
                $values[(string) $item['action_type']] = $value;
            }
        }
        return $values;
    }

    private static function firstValue(mixed $list): ?float
    {
        return is_array($list) && isset($list[0]['value']) ? self::number($list[0]['value']) : null;
    }

    private static function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
