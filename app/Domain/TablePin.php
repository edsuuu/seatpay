<?php

declare(strict_types=1);

namespace App\Domain;

use Random\RandomException;

final class TablePin
{
    /**
     * @throws RandomException
     */
    public static function generate(): string
    {
        return mb_str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }

    public static function matches(string $expected, string $informed): bool
    {
        return hash_equals($expected, mb_trim($informed));
    }
}
