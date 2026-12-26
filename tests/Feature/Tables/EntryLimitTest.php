<?php

declare(strict_types=1);

use App\Domain\BusinessRuleException;
use App\Livewire\Guest\Tab;
use App\Models\Guest;
use App\Services\Tables\TableSessionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Tests\Support\House;

beforeEach(function (): void {
    House::build();
    $this->session = House::open();
    $this->tables = app(TableSessionService::class);
    $this->wrongPin = $this->session->pin === '1234' ? '4321' : '1234';
    $this->from = fn (string $address) => request()->server->set('REMOTE_ADDR', $address);
    $this->miss = fn (int $table = 1) => expect(fn () => $this->tables->join(House::table($table), $this->wrongPin, 'Ana'))
        ->toThrow(BusinessRuleException::class, 'Código errado');
});

test('eight wrong codes in a row lock the entry until the waiter gives another code', function (): void {
    foreach (range(1, 8) as $attempt) {
        ($this->from)("10.0.0.{$attempt}");
        ($this->miss)();
    }

    ($this->from)('10.0.0.9');
    expect(fn () => House::guest($this->session, 'Ana'))->toThrow(BusinessRuleException::class, 'bloqueada')
        ->and($this->session->refresh()->failed_pin_attempts)->toBe(8);

    $oldPin = $this->session->pin;
    $newPin = $this->tables->renewPin($this->session->id);
    expect($newPin)->not->toBe($oldPin)
        ->and($this->tables->join(House::table(), $newPin, 'Ana'))->toHaveLength(64)
        ->and(fn () => $this->tables->join(House::table(), $oldPin, 'Bia'))->toThrow(BusinessRuleException::class, 'Código errado');
});

test('the right code ends the streak of wrong ones', function (): void {
    ($this->miss)();
    House::guest($this->session, 'Ana');

    expect($this->session->refresh()->failed_pin_attempts)->toBe(0);
});

test('eight friends on the same Wi-Fi get in one after the other', function (): void {
    foreach (range(1, 8) as $number) {
        House::guest($this->session, "Amigo {$number}");
    }

    expect(Guest::query()->count())->toBe(8);
});

test('the sixth wrong code in a minute, on the same tab and address, gets 429', function (): void {
    foreach (range(1, 5) as $attempt) {
        ($this->miss)();
    }
    expect(fn () => $this->tables->join(House::table(), $this->wrongPin, 'Ana'))->toThrow(TooManyRequestsHttpException::class)
        ->and(fn () => House::guest($this->session, 'Ana'))->toThrow(TooManyRequestsHttpException::class)
        ->and($this->session->refresh()->failed_pin_attempts)->toBe(5);

    $neighbor = House::open(2);
    expect(House::guest($neighbor, 'Caio')->table_session_id)->toBe($neighbor->id);
    ($this->from)('10.0.0.9');
    House::guest($this->session, 'Bia');

    ($this->from)('127.0.0.1');
    $this->travel(61)->seconds();
    House::guest($this->session, 'Ana');
    expect(Guest::query()->count())->toBe(3);
});

test('errors on another tab do not count', function (): void {
    House::open(2)->update(['pin' => $this->session->pin]);
    foreach (range(1, 5) as $attempt) {
        ($this->miss)(2);
    }

    ($this->miss)();
});

test('the screen answers 429, not a page that says it worked', function (): void {
    $tab = Livewire::test(Tab::class, ['qrToken' => House::table()->qr_token])->set('pin', $this->wrongPin)->set('nickname', 'Ana');
    foreach (range(1, 5) as $attempt) {
        $tab->call('join')->assertSee('Código errado');
    }

    $tab->call('join')->assertStatus(429);
});

test('behind a trusted proxy the address is the one of the guest', function (?string $proxies, string $expected): void {
    config(['trustedproxy.proxies' => $proxies]);
    Route::get('/address', fn (Request $request): string => (string) $request->ip());

    $this->get('/address', ['X-Forwarded-For' => '203.0.113.7'])->assertSeeText($expected);
})->with(['no proxy' => [null, '127.0.0.1'], 'trusted' => ['127.0.0.1, 10.0.0.1', '203.0.113.7']]);
