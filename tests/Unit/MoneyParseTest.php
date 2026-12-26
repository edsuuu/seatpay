<?php

declare(strict_types=1);

use App\Domain\Money;

test('typed money becomes cents without passing through float', function (string $typed, ?int $cents): void {
    expect(Money::parse($typed))->toBe($cents);
})->with([
    ['32', 3200], ['32,5', 3250], ['32,50', 3250], ['32.05', 3205], [' 0,07 ', 7], ['0', 0],
    ['1.234,00', null], ['1.234', null], ['-1', null], ['', null], ['R$ 3', null], ["3\n4", null],
]);

test('what fills the field reads back as the same amount', function (): void {
    expect(array_map(fn (int $cents): ?int => Money::parse(Money::toTyped($cents)), [0, 5, 1050, 9999999]))->toBe([0, 5, 1050, 9999999]);
});
