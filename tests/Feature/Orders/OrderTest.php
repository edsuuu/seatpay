<?php

declare(strict_types=1);

use App\Domain\BusinessRuleException;
use App\Livewire\Guest\Menu;
use App\Livewire\Guest\Tab;
use App\Models\CartLine;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Cart\CartService;
use App\Services\Kitchen\KitchenService;
use App\Services\Orders\OrderService;
use App\Services\Tables\TableSessionService;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Session\FileSessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\House;

beforeEach(function (): void {
    House::build();
    $this->secret = House::secret(House::open(), 'Ana');
    $this->guest = House::guestOf($this->secret);
    $this->cart = app(CartService::class);
    $this->orders = app(OrderService::class);
});

test('one line per unit, each at its station, priced by the database', function (): void {
    $this->cart->add($this->guest, House::item('Sanduíche de pernil')->id, [House::option('Ciabatta'), House::option('Queijo')], 'sem cebola', 2);
    $this->cart->add($this->guest, House::item('Chope')->id, [House::option('500 ml')], '', 1);
    $this->orders->place($this->guest, 'token');

    $units = OrderItem::query()->orderBy('id')->get();
    expect($units->pluck('price_cents')->all())->toBe([3900, 3900, 1800])
        ->and($units->pluck('line')->all())->toBe([1, 1, 2])
        ->and($units->pluck('station_id')->all())->toBe([House::station('kitchen')->id, House::station('kitchen')->id, House::station('bar')->id])
        ->and($units[0]->options)->toBe(['Ciabatta', 'Queijo'])
        ->and($units[0]->note)->toBe('sem cebola')
        ->and($units[0]->guest_id)->toBe($this->guest->id)
        ->and(CartLine::query()->count())->toBe(0);
});

test('the browser has no way to send a price', function (): void {
    $fries = House::item('Batata frita');
    $screen = Livewire::withCookie('seatpay_guest', $this->secret)
        ->test(Menu::class, ['qrToken' => House::table()->qr_token, 'canOrder' => true])
        ->set("choices.{$fries->id}", ['price_cents' => 1])
        ->call('add', $fries->id)
        ->assertSee('Esta opção não é deste item');
    expect(CartLine::query()->count())->toBe(0);

    $screen->set("choices.{$fries->id}", [])->call('add', $fries->id)->call('send');
    expect(OrderItem::query()->sole()->price_cents)->toBe(2400);
});

test('bad options never reach the cart', function (): void {
    $sandwich = House::item('Sanduíche de pernil')->id;
    $bread = House::option('Francês');

    foreach ([
        'Escolha Pão' => [],
        'não é deste item' => [$bread, House::option('300 ml')],
        'no máximo 2' => [$bread, House::option('Queijo'), House::option('Cebola na chapa'), House::option('Abacaxi')],
    ] as $message => $optionIds) {
        expect(fn () => $this->cart->add($this->guest, $sandwich, $optionIds, '', 1))->toThrow(BusinessRuleException::class, $message);
    }
    expect(fn () => $this->cart->add($this->guest, $sandwich, [$bread], '', 21))->toThrow(BusinessRuleException::class, '1 a 20')
        ->and(CartLine::query()->count())->toBe(0);
});

test('a tampered cart line is checked again when the order is sent', function (): void {
    $line = $this->cart->add($this->guest, House::item('Sanduíche de pernil')->id, [House::option('Francês')], '', 1);
    $line->update(['option_ids' => [House::option('500 ml')]]);

    expect(fn () => $this->orders->place($this->guest, 'token'))->toThrow(BusinessRuleException::class)
        ->and(Order::query()->count())->toBe(0);
});

test('a sold out item brings the whole order down and is named', function (): void {
    $this->cart->add($this->guest, House::item('Batata frita')->id, [], '', 1);
    $this->cart->add($this->guest, House::item('Caipirinha')->id, [], '', 1);
    House::item('Caipirinha')->update(['is_available' => false]);

    expect(fn () => $this->orders->place($this->guest, 'token'))->toThrow(BusinessRuleException::class, 'Caipirinha esgotou')
        ->and(Order::query()->count() + OrderItem::query()->count())->toBe(0)
        ->and(CartLine::query()->count())->toBe(2);

    Livewire::withCookie('seatpay_guest', $this->secret)
        ->test(Menu::class, ['qrToken' => House::table()->qr_token, 'canOrder' => true])
        ->assertSee('esgotado');
});

test('the same token sent twice makes one order', function (): void {
    $first = House::order($this->guest, ['Batata frita' => 2], 'token');
    $again = $this->orders->place($this->guest, 'token');

    expect($again->id)->toBe($first->id)
        ->and(OrderItem::query()->count())->toBe(2);
});

test('an old token with new content is refused, never answered as success', function (): void {
    House::order($this->guest, ['Batata frita' => 1], 'token');

    expect(fn () => House::order($this->guest, ['Batata frita' => 1], 'token'))->toThrow(BusinessRuleException::class, 'já foi enviado')
        ->and(Order::query()->count())->toBe(1)
        ->and(CartLine::query()->count())->toBe(1);

    $this->orders->place($this->guest, 'new token');
    expect(Order::query()->count())->toBe(2);
});

test('a session written back by a slow request does not bring the cart or the token back', function (): void {
    $folder = storage_path('framework/testing/session-'.getmypid());
    File::ensureDirectoryExists($folder);
    $handler = new FileSessionHandler(new Filesystem, $folder, 120);
    $sessionId = Str::random(40);
    (new Store('seatpay', $handler, $sessionId))->save();
    $table = House::table(2);
    $session = House::open(2);
    $kitchen = app(KitchenService::class);

    // A consulta periódica começa antes de tudo e lê a sessão.
    $slowRequest = new Store('seatpay', $handler, $sessionId);
    $slowRequest->start();

    $secret = House::secret($session, 'Bia');
    $screen = Livewire::withCookie('seatpay_guest', $secret)->test(Menu::class, ['qrToken' => $table->qr_token, 'canOrder' => true]);
    $screen->call('add', House::item('Batata frita')->id)->call('send');

    // E termina depois, regravando tudo o que leu.
    $slowRequest->save();
    File::deleteDirectory($folder);

    $guest = app(TableSessionService::class)->guestAt($table, $secret);
    expect($guest?->nickname)->toBe('Bia')
        ->and($this->cart->lines($guest))->toBeEmpty()
        ->and($kitchen->queue(House::station('kitchen')->id)->groupBy('order_id'))->toHaveCount(1);

    $screen->call('add', House::item('Batata frita')->id)->call('send');

    expect($kitchen->queue(House::station('kitchen')->id)->groupBy('order_id'))->toHaveCount(2);
});

test('text typed by a guest is escaped on the tab', function (): void {
    $this->cart->add($this->guest, House::item('Batata frita')->id, [], '<script>alert(1)</script>', 1);
    $this->orders->place($this->guest, 'token');

    Livewire::withCookie('seatpay_guest', $this->secret)
        ->test(Tab::class, ['qrToken' => House::table()->qr_token])
        ->assertSee('<script>alert(1)</script>')
        ->assertDontSee('<script>alert(1)</script>', false);
});
