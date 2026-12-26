<?php

declare(strict_types=1);

namespace App\Domain;

final class Money
{
    public static function format(int $cents): string
    {
        $absolute = abs($cents);

        return sprintf('%sR$ %s,%02d', $cents < 0 ? '-' : '', number_format(intdiv($absolute, 100), 0, ',', '.'), $absolute % 100);
    }

    /**
     * O que a pessoa digita ("32", "32,5" ou "32,50") em centavos, sem passar por float. Nulo quando não é valor.
     */
    public static function parse(string $typed): ?int
    {
        if (preg_match('/^(\d{1,5})(?:[.,](\d{1,2}))?$/D', mb_trim($typed), $parts) !== 1) {
            return null;
        }

        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    /**
     * O valor como a pessoa digita, para preencher um campo.
     */
    public static function toTyped(int $cents): string
    {
        return sprintf('%d,%02d', intdiv($cents, 100), $cents % 100);
    }
}
