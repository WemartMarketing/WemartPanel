<?php

declare(strict_types=1);

namespace Wemart\Painel\Support;

final class Money
{
    /**
     * Interpreta um valor digitado em pt-BR ("1.234,56", "20", "20,5") ou com ponto decimal ("20.50").
     * Retorna null se o texto não for um valor válido e não negativo.
     */
    public static function parse(mixed $input): ?float
    {
        if (is_int($input) || is_float($input)) {
            return is_finite((float) $input) && $input >= 0 ? round((float) $input, 2) : null;
        }
        if (!is_string($input)) {
            return null;
        }
        $text = preg_replace('/^R\$|\s|\x{00A0}/u', '', trim($input)) ?? '';
        if (preg_match('/^(\d+|\d{1,3}(\.\d{3})+)(,\d{1,2})?$/', $text) === 1) {
            $text = str_replace(['.', ','], ['', '.'], $text);
        } elseif (preg_match('/^\d+\.\d{1,2}$/', $text) !== 1) {
            return null;
        }
        return round((float) $text, 2);
    }

    public static function cents(float $value): int
    {
        return (int) round($value * 100);
    }
}
