<?php

declare(strict_types=1);

use App\Domain\ItemStatusEnum;
use App\Domain\StaffRoleEnum;
use App\Livewire\Guest\Menu;
use App\Livewire\Station\Board;
use App\Livewire\Station\SoldOut;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\Cart\CartService;
use App\Services\Orders\OrderService;
use Livewire\Livewire;
use Tests\Support\House;

beforeEach(function (): void {
    House::build();
    $this->kitchen = User::query()->where('email', 'cozinha@seatpay.test')->sole();
    $this->bar = User::query()->where('email', 'bar@seatpay.test')->sole();
});

test('a mixed order becomes one ticket at each station, with options, note and who asked', function (): void {
    $ana = House::guest(House::open(), 'Ana');
    app(CartService::class)->add($ana, House::item('Sanduíche de pernil')->id, [House::option('Ciabatta')], 'sem cebola', 1);
    app(CartService::class)->add($ana, House::item('Chope')->id, [House::option('500 ml')], '', 3);
    app(OrderService::class)->place($ana, 'mixed-order');

    Livewire::actingAs($this->kitchen)->test(Board::class)
        ->assertSeeInOrder(['Mesa 1', 'Ana', '1× Sanduíche de pernil', 'Ciabatta', 'sem cebola'])
        ->assertDontSee('Chope');
    Livewire::actingAs($this->bar)->test(Board::class)
        ->assertSeeInOrder(['Mesa 1', 'Ana', '3× Chope', '500 ml'])
        ->assertDontSee('pernil');
});

test('the rail goes from the oldest to the newest and writes who is late', function (): void {
    House::orderForTable(House::open(2), ['Batata frita' => 1]);
    $this->travel(13)->minutes();
    House::orderForTable(House::open(1), ['Batata frita' => 1]);

    Livewire::actingAs($this->kitchen)->test(Board::class)
        ->assertSeeInOrder(['Mesa 2', '+13 min, atrasada', 'Mesa 1', 'há 0 min'])
        ->assertSeeInOrder(['2 pedidos', '1 atrasado']);
});

test('the buttons only exist in the ticket that came down', function (): void {
    $order = House::orderForTable(House::open(), ['Batata frita' => 1]);

    Livewire::actingAs($this->kitchen)->test(Board::class)
        ->assertDontSee('Começar')
        ->call('lower', $order->id)->assertSee('Começar')
        ->call('lower', $order->id)->assertDontSee('Começar');
});

test('two screens touching ready move the ticket once', function (): void {
    $order = House::orderForTable(House::open(), ['Batata frita' => 2]);
    $first = Livewire::actingAs($this->kitchen)->test(Board::class)->call('lower', $order->id)->call('start', $order->id);
    $second = Livewire::actingAs($this->kitchen)->test(Board::class)->call('lower', $order->id);

    $first->call('ready', $order->id)->assertDontSeeHtml('data-testid="ticket"');
    $readyAt = OrderItem::query()->firstOrFail()->updated_at;
    $this->travel(1)->minutes();
    $second->call('ready', $order->id)->assertDontSeeHtml('data-testid="ticket"')->assertDontSee('Não deu certo');

    expect(OrderItem::query()->distinct()->pluck('status')->all())->toBe([ItemStatusEnum::Ready])
        ->and(OrderItem::query()->firstOrFail()->updated_at?->equalTo($readyAt))->toBeTrue();
});

test('the bar sending an order or item of the kitchen changes nothing', function (): void {
    $order = House::orderForTable(House::open(), ['Batata frita' => 1]);
    $fries = House::item('Batata frita');

    Livewire::actingAs($this->bar)->test(Board::class)->call('start', $order->id)->call('ready', $order->id);
    Livewire::actingAs($this->bar)->test(SoldOut::class)->assertDontSee('Batata frita')->call('markSoldOut', $fries->id)->assertSee('Nada mudou');

    expect(OrderItem::query()->sole()->status)->toBe(ItemStatusEnum::Received)
        ->and($fries->refresh()->is_available)->toBeTrue();
});

test('the address does not take a person to another station', function (): void {
    House::orderForTable(House::open(), ['Batata frita' => 1]);

    Livewire::withQueryParams(['estacao' => 'kitchen'])->actingAs($this->bar)->test(Board::class)->assertDontSee('Batata frita')->assertDontSee('Estações');
    Livewire::withQueryParams(['estacao' => 'bar'])->actingAs(House::staff(StaffRoleEnum::Manager))->test(SoldOut::class)->assertSee('Chope')->assertDontSee('Batata frita');
});

test('what the station marks as sold out shows up sold out for the guest', function (): void {
    $secret = House::secret(House::open(), 'Ana');
    $caipirinha = House::item('Caipirinha');
    $menu = Livewire::withCookie('seatpay_guest', $secret)->test(Menu::class, ['qrToken' => House::table()->qr_token, 'canOrder' => true])->assertDontSee('esgotado');

    $soldOut = Livewire::actingAs($this->bar)->test(SoldOut::class)->call('markSoldOut', $caipirinha->id);
    $menu->call('$refresh')->assertSee('esgotado');

    $soldOut->call('markAvailable', $caipirinha->id);
    $menu->call('$refresh')->assertDontSee('esgotado');
});

test('an empty kitchen says so', function (): void {
    Livewire::actingAs($this->kitchen)->test(Board::class)->assertSee('Tudo em dia')->assertSee('0 pedidos');
});
