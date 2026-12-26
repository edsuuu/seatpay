<?php

declare(strict_types=1);

namespace App\Domain;

final class EqualSplit
{
    /**
     * Partes inteiras que somam o valor; as primeiras levam o centavo que sobra. Valor menor que o número de
     * partes é recusado, então nenhuma parte é zero.
     *
     * @return array<int, int>
     *
     * @throws BusinessRuleException
     */
    public static function parts(int $amountCents, int $parts): array
    {
        if ($parts < 1 || $amountCents < $parts) {
            throw new BusinessRuleException('O valor é pequeno demais para dividir em tantas partes.');
        }

        $base = intdiv($amountCents, $parts);
        $extra = $amountCents % $parts;

        return [...array_fill(0, $extra, $base + 1), ...array_fill(0, $parts - $extra, $base)];
    }
}
