<?php

declare(strict_types=1);

namespace App\Domain;

final class GuestMark
{
    /**
     * A inicial de cada pessoa ou, se outra começa igual, o menor começo do apelido que não se repete.
     *
     * @param  array<int, string>  $nicknames
     * @return array<int, string>
     */
    public static function all(array $nicknames): array
    {
        $marks = [];
        foreach ($nicknames as $id => $nickname) {
            $others = array_diff_key($nicknames, [$id => $nickname]);
            $marks[$id] = self::shortest($nickname, $others);
        }

        return $marks;
    }

    /**
     * @param  array<int, string>  $others
     */
    private static function shortest(string $nickname, array $others): string
    {
        for ($length = 1; $length < mb_strlen($nickname); $length++) {
            $start = mb_substr($nickname, 0, $length);
            $isTaken = array_any($others, fn (string $other): bool => mb_strtolower(mb_substr($other, 0, $length)) === mb_strtolower($start));
            if (! $isTaken && $start === mb_trim($start)) {
                return mb_ucfirst($start);
            }
        }

        return mb_ucfirst($nickname);
    }
}
