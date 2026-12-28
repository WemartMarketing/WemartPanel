<?php

declare(strict_types=1);

namespace Wemart\Painel\Metrics;

use Wemart\Painel\Support\Money;
use Wemart\Painel\Support\UserError;

final class Classifier
{
    /** @param array{blue_max:float,green_max:float,yellow_max:float} $limits */
    public static function classify(?float $cost, array $limits): string
    {
        if ($cost === null) {
            return 'none';
        }
        // Compara em centavos: a cor sempre corresponde ao valor exibido.
        $cents = Money::cents($cost);
        if ($cents < Money::cents($limits['blue_max'])) {
            return 'blue';
        }
        if ($cents < Money::cents($limits['green_max'])) {
            return 'green';
        }
        return $cents < Money::cents($limits['yellow_max']) ? 'yellow' : 'red';
    }

    /**
     * @param array<string,mixed> $input
     * @return array{blue_max:float,green_max:float,yellow_max:float}
     */
    public static function validate(array $input): array
    {
        $names = ['blue_max' => 'azul', 'green_max' => 'verde', 'yellow_max' => 'amarela'];
        $limits = [];
        $errors = [];
        foreach ($names as $field => $name) {
            $value = Money::parse($input[$field] ?? null);
            if ($value === null || $value > 9999999999) {
                $errors[$field] = "Informe um valor válido para a faixa {$name}, por exemplo 20,00.";
                continue;
            }
            $limits[$field] = $value;
        }
        if ($errors === []) {
            if ($limits['green_max'] <= $limits['blue_max']) {
                $errors['green_max'] = 'O limite da faixa verde deve ser maior que o da azul.';
            }
            if ($limits['yellow_max'] <= $limits['green_max']) {
                $errors['yellow_max'] = 'O limite da faixa amarela deve ser maior que o da verde.';
            }
        }
        if ($errors !== []) {
            throw new UserError('Confira os limites informados.', 422, 'invalid', $errors);
        }
        return $limits;
    }
}
