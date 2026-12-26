<?php

declare(strict_types=1);

use App\Domain\PaymentStatusEnum;
use App\Domain\SessionStatusEnum;
use App\Models\DayClosing;
use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Option;
use App\Models\Payment;
use App\Models\Station;
use App\Models\TableSession;
use App\Models\User;
use Tests\Support\House;
use Tests\Support\Invariants;

test('the sample house has the promised size and only test addresses', function (): void {
    $this->artisan('seatpay:demo')->assertSuccessful();

    expect([Station::query()->count(), MenuCategory::query()->count(), MenuItem::query()->count(), DiningTable::query()->count(), User::query()->count()])->toBe([2, 5, 24, 12, 5])
        ->and(Option::query()->count())->toBeGreaterThan(0)
        ->and(User::query()->where('email', 'not like', '%@seatpay.test')->count())->toBe(0)
        ->and(TableSession::query()->count())->toBe(0);
});

test('the sample night goes through the real services and leaves one table to split', function (): void {
    $this->artisan('seatpay:demo', ['--night' => true])->assertSuccessful()->expectsOutputToContain('para dividir');
    $open = TableSession::query()->where('status', SessionStatusEnum::Open)->sole();
    $closing = DayClosing::query()->sole();

    expect(Invariants::violations())->toBe([])
        ->and(House::bill($open)->dueCents)->toBeGreaterThan(0)
        ->and($open->guests()->count())->toBe(4)
        ->and($closing->sessions_count)->toBe(14)
        ->and($closing->total_cents)->toBe((int) Payment::query()->where('status', PaymentStatusEnum::Approved)->sum('amount_cents'))
        ->and($closing->refunded_cents)->toBeGreaterThan(0)
        ->and(now()->diffInSeconds(new DateTimeImmutable))->toBeLessThan(5);
});

test('it never touches a base that already has data', function (): void {
    House::build();

    $this->artisan('seatpay:demo')->assertFailed()->expectsOutputToContain('base vazia');
    expect(DiningTable::query()->count())->toBe(3);
});
