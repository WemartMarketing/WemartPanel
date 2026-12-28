<?php

declare(strict_types=1);

namespace Wemart\Painel\Service;

use Wemart\Painel\Metrics\MetricCatalog;
use Wemart\Painel\Repository\CacheRepository;
use Wemart\Painel\Repository\SettingsRepository;
use Wemart\Painel\Support\UserError;

/** Métricas exibidas no painel e a ordem delas. */
final class PanelService
{
    private const KEY = 'panel_metrics';
    private const MAX_DYNAMIC = 60;

    private SettingsRepository $settings;
    private CacheRepository $cache;

    public function __construct(SettingsRepository $settings, CacheRepository $cache)
    {
        $this->settings = $settings;
        $this->cache = $cache;
    }

    /** @return string[] */
    public function selected(): array
    {
        // Ignora métricas retiradas do catálogo em versões futuras.
        $saved = array_values(array_filter($this->settings->get(self::KEY) ?? [], static fn ($id) => is_string($id) && MetricCatalog::find($id) !== null));
        return $saved === [] ? MetricCatalog::DEFAULTS : $saved;
    }

    /** Colunas na ordem escolhida, para montar as tabelas. */
    public function columns(): array
    {
        return array_map(static fn (string $id) => MetricCatalog::find($id), $this->selected());
    }

    /** Catálogo completo para a tela "Personalizar painel". */
    public function editor(): array
    {
        $selected = $this->selected();
        $catalog = MetricCatalog::all();
        $dynamic = array_merge(
            array_filter($selected, static fn ($id) => !isset($catalog[$id])),
            array_slice($this->recordedActions(), 0, self::MAX_DYNAMIC)
        );
        foreach (array_unique($dynamic) as $id) {
            $catalog[$id] = MetricCatalog::find($id);
        }
        return ['catalog' => array_values(array_filter($catalog)), 'selected' => $selected, 'defaults' => MetricCatalog::DEFAULTS];
    }

    /** @param array<string,mixed> $input */
    public function save(array $input): array
    {
        $metrics = $input['metrics'] ?? null;
        if (!is_array($metrics) || $metrics === []) {
            throw new UserError('Escolha pelo menos uma métrica.');
        }
        foreach ($metrics as $id) {
            if (!is_string($id) || MetricCatalog::find($id) === null) {
                throw new UserError('Uma das métricas escolhidas não existe. Recarregue a página e tente novamente.');
            }
        }
        if (count($metrics) > 100) {
            throw new UserError('Escolha no máximo 100 métricas.');
        }
        $metrics = array_values(array_unique($metrics));
        $this->settings->put(self::KEY, $metrics);
        return $this->columns();
    }

    /** Ações vistas nos dados já em cache que não têm métrica própria, como conversões personalizadas. */
    private function recordedActions(): array
    {
        $found = [];
        foreach ($this->cache->recent('insights', 20) as $data) {
            foreach ($data['rows'] ?? [] as $row) {
                foreach ($row['actions'] ?? [] as $action) {
                    $type = (string) ($action['action_type'] ?? '');
                    if (!isset($found[$type]) && MetricCatalog::isDynamic($type)) {
                        $found[$type] = MetricCatalog::DYNAMIC_PREFIX . $type;
                    }
                }
            }
        }
        sort($found);
        return $found;
    }
}
