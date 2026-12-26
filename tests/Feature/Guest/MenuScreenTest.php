<?php

declare(strict_types=1);

use App\Livewire\Guest\Menu;
use App\Models\CartLine;
use App\Models\MenuItem;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\House;

beforeEach(function (): void {
    House::build();
    $this->secret = House::secret(House::open(), 'Ana');
    $this->guest = House::guestOf($this->secret);
    $this->menu = fn (): Testable => Livewire::withCookie('seatpay_guest', $this->secret)
        ->test(Menu::class, ['qrToken' => House::table()->qr_token, 'canOrder' => true]);
});

test('the price on the button adds options and quantity', function (): void {
    $sandwich = House::item('Sanduíche de pernil');
    [$bread, $extras] = $sandwich->optionGroups->all();

    ($this->menu)()
        ->assertSee('escolha 1')->assertSee('até 2, se quiser')
        ->set("choices.{$sandwich->id}.{$bread->id}", (string) House::option('Ciabatta'))
        ->set("choices.{$sandwich->id}.{$extras->id}", [(string) House::option('Queijo')])
        ->set("quantities.{$sandwich->id}", '2')
        ->assertSee('R$ 78,00')
        ->call('add', $sandwich->id)
        ->assertSee('Enviar pedido: 2 por')
        ->assertDispatched('line-added');
});

test('a refused line says why inside the dish', function (): void {
    ($this->menu)()->call('add', House::item('Sanduíche de pernil')->id)
        ->assertSet('noticeAt', 'dish-'.House::item('Sanduíche de pernil')->id)
        ->assertSee('Escolha Pão.');

    expect(CartLine::query()->count())->toBe(0);
});

test('the quantity of a line changes in place and never leaves 1 to 20', function (): void {
    $menu = ($this->menu)()->call('add', House::item('Caipirinha')->id);
    $lineId = CartLine::query()->sole()->id;

    $menu->call('changeQuantity', $lineId, 3)->assertSee('R$ 66,00');
    $menu->call('changeQuantity', $lineId, 0)->assertSee('Escolha de 1 a 20 unidades.');
    expect(CartLine::query()->sole()->quantity)->toBe(3);
});

test('a sold out item is marked, and a line that sold out says so before sending', function (): void {
    $menu = ($this->menu)()->call('add', House::item('Caipirinha')->id);
    MenuItem::query()->where('name', 'Caipirinha')->update(['is_available' => false]);

    $menu->call('$refresh')->assertSee('esgotado')->assertSee('Caipirinha esgotou.')->assertDontSee('Enviar pedido')
        ->call('send')->assertSee('Caipirinha esgotou.')->assertDontSee('Pedido enviado');
});

test('the menu starts open on an empty tab and closed after the first order', function (): void {
    ($this->menu)()->assertSet('startsOpen', true);
    House::order($this->guest, ['Caipirinha' => 1]);
    ($this->menu)()->assertSet('startsOpen', false);
});

test('an empty menu says what to do', function (): void {
    MenuItem::query()->update(['is_active' => false]);

    ($this->menu)()->assertSee('Pergunte ao garçom');
});
