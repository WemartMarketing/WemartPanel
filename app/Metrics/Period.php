<?php

declare(strict_types=1);

namespace Wemart\Painel\Metrics;

use DateTimeImmutable;
use DateTimeZone;
use Wemart\Painel\Support\UserError;

/** Intervalo de datas (inclusive) no calendário da conta de anúncios. */
final class Period
{
    private const MAX_MONTHS = 37;

    public string $since;
    public string $until;
    public bool $includesToday;

    private function __construct(DateTimeImmutable $since, DateTimeImmutable $until, DateTimeImmutable $today)
    {
        $this->since = $since->format('Y-m-d');
        $this->until = $until->format('Y-m-d');
        $this->includesToday = $until >= $today;
    }

    /**
     * "Hoje", "ontem" etc. são resolvidos no fuso da conta. Como no Gerenciador de Anúncios,
     * os últimos 7 e 30 dias terminam ontem.
     */
    public static function resolve(string $preset, ?string $since, ?string $until, string $timezone, ?DateTimeImmutable $now = null): self
    {
        $zone = new DateTimeZone(in_array($timezone, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true) ? $timezone : 'America/Sao_Paulo');
        $today = ($now ?? new DateTimeImmutable('now'))->setTimezone($zone)->setTime(0, 0);
        $yesterday = $today->modify('-1 day');

        switch ($preset) {
            case 'today':
                return new self($today, $today, $today);
            case 'yesterday':
                return new self($yesterday, $yesterday, $today);
            case 'last_7d':
                return new self($today->modify('-7 days'), $yesterday, $today);
            case 'last_30d':
                return new self($today->modify('-30 days'), $yesterday, $today);
            case 'this_month':
                return new self($today->modify('first day of this month'), $today, $today);
            case 'last_month':
                return new self($today->modify('first day of last month'), $today->modify('last day of last month'), $today);
            case 'custom':
                return self::custom($since, $until, $zone, $today);
        }
        throw new UserError('Período inválido.');
    }

    private static function custom(?string $since, ?string $until, DateTimeZone $zone, DateTimeImmutable $today): self
    {
        $start = self::parse($since, $zone);
        $end = self::parse($until, $zone);
        if ($start === null || $end === null) {
            throw new UserError('Informe a data inicial e a data final.');
        }
        if ($start > $end) {
            throw new UserError('A data inicial deve ser anterior ou igual à data final.');
        }
        // Margem de um dia: em outro fuso, a conta pode ainda estar no dia anterior.
        if ($start > $today->modify('+1 day')) {
            throw new UserError('A data inicial não pode estar no futuro.');
        }
        if ($start < $today->modify('-' . self::MAX_MONTHS . ' months')) {
            throw new UserError('A Meta só fornece dados dos últimos 37 meses. Escolha uma data inicial mais recente.');
        }
        $start = min($start, $today);
        return new self($start, max($start, min($end, $today)), $today);
    }

    private static function parse(?string $date, DateTimeZone $zone): ?DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $date, $zone);
        return $parsed !== false && $parsed->format('Y-m-d') === $date ? $parsed : null;
    }
}
