<?php

declare(strict_types=1);

namespace Wemart\Painel\Metrics;

use DateTimeImmutable;
use Exception;

/** Situação atual da CAMPANHA, sem confundir com a de conjuntos ou anúncios. */
final class CampaignStatus
{
    /** Todos os valores de effective_status de campanha na Marketing API. */
    public const ALL = ['ACTIVE', 'PAUSED', 'ARCHIVED', 'DELETED', 'IN_PROCESS', 'WITH_ISSUES'];

    private const LABELS = [
        'PAUSED' => ['paused', 'Pausada'], 'ARCHIVED' => ['archived', 'Arquivada'], 'DELETED' => ['deleted', 'Excluída'],
        'IN_PROCESS' => ['in_process', 'Em processamento'], 'WITH_ISSUES' => ['with_issues', 'Com problemas'],
    ];

    /**
     * A Meta mantém effective_status=ACTIVE mesmo após a data de término.
     * Campanhas já encerradas pelo calendário não contam como ativas.
     */
    public static function isRunning(array $campaign, ?int $now = null): bool
    {
        $now = $now ?? time();
        if (($campaign['effective_status'] ?? '') !== 'ACTIVE' || self::ended($campaign['stop_time'] ?? null, $now)) {
            return false;
        }
        $adsets = (array) ($campaign['adsets'] ?? []);
        foreach ($adsets as $adset) {
            if (!self::ended($adset['end_time'] ?? null, $now)) {
                return true;
            }
        }
        return $adsets === [];
    }

    /** @return array{0:string,1:string} chave e rótulo */
    public static function describe(array $campaign): array
    {
        $status = (string) ($campaign['effective_status'] ?? '');
        if ($status === 'ACTIVE') {
            if (!self::isRunning($campaign)) {
                return ['ended', 'Encerrada'];
            }
            $active = array_filter($campaign['adsets'] ?? [], static fn ($adset) => ($adset['effective_status'] ?? '') === 'ACTIVE');
            return [$active === [] ? 'active_no_adsets' : 'active', 'Ativa'];
        }
        return self::LABELS[$status] ?? ['other', $status === '' ? 'Status não informado' : 'Outro status: ' . $status];
    }

    private static function ended(mixed $date, int $now): bool
    {
        if (!is_string($date) || $date === '') {
            return false;
        }
        try {
            $timestamp = (new DateTimeImmutable($date))->getTimestamp();
        } catch (Exception $e) {
            return false;
        }
        return $timestamp > 0 && $timestamp <= $now; // 0 = sem data de término
    }
}
