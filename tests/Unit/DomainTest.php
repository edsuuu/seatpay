<?php

declare(strict_types=1);

use App\Domain\BillSummary;
use App\Domain\BusinessRuleException;
use App\Domain\EqualSplit;
use App\Domain\GuestMark;
use App\Domain\Money;
use App\Domain\OptionSelection;
use App\Domain\PaymentStatusEnum;
use App\Domain\TablePin;

test('money is written in reais from whole cents', function (int $cents, string $expected): void {
    expect(Money::format($cents))->toBe($expected);
})->with([
    [0, 'R$ 0,00'],
    [5, 'R$ 0,05'],
    [3334, 'R$ 33,34'],
    [123456789, 'R$ 1.234.567,89'],
    [-250, '-R$ 2,50'],
]);

test('each guest gets the shortest mark nobody else has', function (array $nicknames, array $marks): void {
    expect(GuestMark::all($nicknames))->toBe($marks);
})->with([
    'different initials' => [[1 => 'Ana', 2 => 'caio'], [1 => 'A', 2 => 'C']],
    'same initial' => [[1 => 'Ana', 2 => 'Alice', 3 => 'Bia'], [1 => 'An', 2 => 'Al', 3 => 'B']],
    'one name starts the other' => [[1 => 'Ana', 2 => 'anabela'], [1 => 'Ana', 2 => 'Anab']],
    'accent' => [[1 => 'Érica', 2 => 'Eva'], [1 => 'É', 2 => 'E']],
]);

$groups = [
    ['name' => 'Pão', 'min' => 1, 'max' => 1, 'options' => [10 => 0, 11 => 300]],
    ['name' => 'Extras', 'min' => 0, 'max' => 2, 'options' => [20 => 400, 21 => 200, 22 => 200]],
];

test('unit price is the item plus the chosen options', function () use ($groups): void {
    expect(OptionSelection::unitPriceCents(3200, $groups, [11, 20, 21]))->toBe(4100)
        ->and(OptionSelection::unitPriceCents(3200, $groups, [10]))->toBe(3200)
        ->and(OptionSelection::unitPriceCents(1000, [], []))->toBe(1000);
});

test('invalid option choices are refused', function (array $chosen, string $message) use ($groups): void {
    expect(fn () => OptionSelection::unitPriceCents(3200, $groups, $chosen))->toThrow(BusinessRuleException::class, $message);
})->with([
    'required group empty' => [[], 'Escolha Pão.'],
    'above the maximum' => [[10, 20, 21, 22], 'no máximo 2'],
    'option of another item' => [[10, 99], 'não é deste item'],
    'repeated option' => [[10, 20, 20], 'duas vezes'],
]);

test('table pin has four digits and only matches itself', function (): void {
    foreach (range(1, 200) as $attempt) {
        expect(TablePin::generate())->toMatch('/^\d{4}$/');
    }

    expect(TablePin::matches('0042', '0042'))->toBeTrue()
        ->and(TablePin::matches('0042', '42'))->toBeFalse()
        ->and(TablePin::matches('0042', ''))->toBeFalse();
});

test('bill summary splits every cent between paid, in progress and due', function (): void {
    $summary = BillSummary::fromUnits([
        ['price_cents' => 1000, 'payment_status' => PaymentStatusEnum::Approved],
        ['price_cents' => 200, 'payment_status' => PaymentStatusEnum::Pending],
        ['price_cents' => 30, 'payment_status' => PaymentStatusEnum::Refunding],
        ['price_cents' => 4, 'payment_status' => null],
    ]);

    expect([$summary->totalCents, $summary->paidCents, $summary->inProgressCents, $summary->dueCents])->toBe([1234, 1000, 230, 4])
        ->and($summary->isSettled())->toBeFalse()
        ->and(BillSummary::fromUnits([])->isSettled())->toBeFalse()
        ->and(BillSummary::fromUnits([['price_cents' => 1, 'payment_status' => PaymentStatusEnum::Approved]])->isSettled())->toBeTrue();
});

test('stubs, the table stub and the open shares add up to what is due', function (): void {
    $summary = BillSummary::fromUnits([
        ['price_cents' => 1000, 'payment_status' => null, 'guest_id' => 7],
        ['price_cents' => 500, 'payment_status' => null, 'guest_id' => 7],
        ['price_cents' => 30, 'payment_status' => null, 'guest_id' => null],
        ['price_cents' => 4, 'payment_status' => null, 'is_share' => true],
        ['price_cents' => 90, 'payment_status' => PaymentStatusEnum::Approved, 'guest_id' => 8],
    ]);

    expect($summary->stubs)->toBe([7 => 1500, 0 => 30])
        ->and($summary->openSharesCents)->toBe(4)
        ->and($summary->dueCents)->toBe(1534);
});

test('one hundred reais in three', function (): void {
    expect(EqualSplit::parts(10000, 3))->toBe([3334, 3333, 3333]);
});

test('equal split: exact sum, at most one cent apart and no empty part', function (): void {
    $wrong = [];
    foreach (range(2, 20) as $parts) {
        for ($cents = $parts; $cents <= 100_000; $cents++) {
            $amounts = EqualSplit::parts($cents, $parts);
            if (count($amounts) !== $parts || array_sum($amounts) !== $cents || max($amounts) - min($amounts) > 1 || min($amounts) < 1) {
                $wrong[] = "{$cents} in {$parts}";
            }
        }
    }

    expect($wrong)->toBe([]);
});

test('equal split refuses less than one cent each', function (int $cents, int $parts): void {
    expect(fn () => EqualSplit::parts($cents, $parts))->toThrow(BusinessRuleException::class, 'pequeno demais');
})->with([[1, 2], [19, 20], [0, 2], [-5, 2], [5, 0]]);
