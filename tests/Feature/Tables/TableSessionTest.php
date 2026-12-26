<?php

declare(strict_types=1);

use App\Domain\BusinessRuleException;
use App\Domain\StaffRoleEnum;
use App\Livewire\Floor\TableDetail;
use App\Livewire\Guest\Menu;
use App\Livewire\Guest\Stubs;
use App\Livewire\Guest\Tab;
use App\Models\CartLine;
use App\Models\Guest;
use App\Models\Order;
use App\Models\Payment;
use App\Models\TableSession;
use App\Services\Tables\TableSessionService;
use Livewire\Livewire;
use Tests\Support\House;

beforeEach(fn () => House::build());

test('the waiter opens a free table and sees the code', function (): void {
    Livewire::actingAs(House::staff(StaffRoleEnum::Waiter))
        ->test(TableDetail::class, ['tableId' => (string) House::table()->id])
        ->call('open')
        ->assertSee(TableSession::query()->sole()->pin);
});

test('a table never has two open sessions', function (): void {
    House::open();

    expect(fn () => House::open())->toThrow(BusinessRuleException::class, 'já está aberta')
        ->and(TableSession::query()->count())->toBe(1);
});

test('without an open session the menu shows and nobody joins or orders', function (): void {
    Livewire::test(Tab::class, ['qrToken' => House::table()->qr_token])
        ->assertSee('Chame o garçom')
        ->assertSee('Sanduíche de pernil')
        ->set('pin', '0000')->set('nickname', 'Ana')->call('join')
        ->assertSee('A mesa ainda não foi aberta');
    Livewire::test(Menu::class, ['qrToken' => House::table()->qr_token, 'canOrder' => false])->call('add', House::item('Caipirinha')->id)->call('send');

    expect(Guest::query()->count() + CartLine::query()->count() + Order::query()->count())->toBe(0);
});

test('the right code lets the guest in and the cookie secret is only stored as a hash', function (): void {
    $session = House::open();
    $secret = House::secret($session, '  Ana   Clara ');
    $guest = Guest::query()->sole();

    expect($guest->nickname)->toBe('Ana Clara')
        ->and($guest->token_hash)->toBe(hash('sha256', $secret))
        ->and(app(TableSessionService::class)->guestAt(House::table(), $secret)?->id)->toBe($guest->id);
});

test('who is inside sees the own nickname and the code for friends', function (): void {
    $session = House::open();

    Livewire::withCookie('seatpay_guest', House::secret($session, 'Ana'))
        ->test(Tab::class, ['qrToken' => House::table()->qr_token])
        ->assertSee('Você é Ana.')
        ->assertSee($session->pin);
});

test('a wrong code does not let anyone in', function (): void {
    $session = House::open();
    $wrongPin = $session->pin === '1234' ? '4321' : '1234';

    Livewire::test(Tab::class, ['qrToken' => House::table()->qr_token])
        ->set('pin', $wrongPin)->set('nickname', 'Ana')->call('join')
        ->assertSee('Código errado');

    expect(Guest::query()->count())->toBe(0)
        ->and($session->refresh()->failed_pin_attempts)->toBe(1);
});

test('a nickname already on the tab is refused, whatever the case', function (): void {
    $session = House::open();
    House::guest($session, 'Ana');

    expect(fn () => House::guest($session, 'ANA'))->toThrow(BusinessRuleException::class, 'apelido')
        ->and(Guest::query()->count())->toBe(1);
});

test('a device of table 1 can do nothing at table 2', function (): void {
    $secret = House::secret(House::open(1), 'Ana');
    $neighbor = House::guest(House::open(2), 'Caio');
    House::order($neighbor, ['Caipirinha' => 1]);
    $qrToken = House::table(2)->qr_token;

    Livewire::withCookie('seatpay_guest', $secret)->test(Tab::class, ['qrToken' => $qrToken])
        ->assertSee('Código da mesa')
        ->assertDontSeeHtml('data-testid="tab-item"');
    Livewire::withCookie('seatpay_guest', $secret)->test(Menu::class, ['qrToken' => $qrToken, 'canOrder' => true])
        ->call('add', House::item('Caipirinha')->id)
        ->assertSee('Entre na comanda')
        ->call('send')
        ->assertSee('Entre na comanda');
    Livewire::withCookie('seatpay_guest', $secret)->test(Stubs::class, ['qrToken' => $qrToken])
        ->assertDontSee('A conta')
        ->call('payRest', 2200)
        ->assertSee('Entre na comanda');

    expect(CartLine::query()->count())->toBe(0)
        ->and(Order::query()->count())->toBe(1)
        ->and(Payment::query()->count())->toBe(0);
});

test('a removed device is out', function (): void {
    $secret = House::secret(House::open(), 'Ana');
    House::guestOf($secret)->update(['revoked_at' => now()]);

    expect(app(TableSessionService::class)->guestAt(House::table(), $secret))->toBeNull()
        ->and(fn () => House::order(House::guestOf($secret), ['Caipirinha' => 1]))->toThrow(BusinessRuleException::class, 'saiu da comanda');
});
