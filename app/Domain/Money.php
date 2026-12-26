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
}
