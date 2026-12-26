<?php

declare(strict_types=1);

use App\Domain\BusinessRuleException;
use App\Domain\ItemStatusEnum;
use App\Domain\SessionStatusEnum;
use App\Domain\StaffRoleEnum;
use App\Livewire\Floor\OrderEntry;
use App\Livewire\Floor\TableDetail;
use App\Livewire\Floor\Tables;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\TableSession;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\House;

beforeEach(function (): void {
    House::build();
    $this->actingAs(House::staff(StaffRoleEnum::Waiter));
    $this->detail = fn (int $table = 1): Testable => Livewire::test(TableDetail::class, ['tableId' => (string) House::table($table)->id]);
    $this->entry = fn (int $table = 1): Testable => Livewire::test(OrderEntry::class, ['tableId' => (string) House::table($table)->id]);
});

test('the grid sums up each table', function (): void {
    $session = House::open(2);
    $ana = House::guest($session, 'Ana');
    House::order($ana, ['Caipirinha' => 1]);
    House::pix($ana);

    Livewire::test(Tables::class)->assertSeeInOrder(['Mesa 1', 'livre', 'Mesa 2', 'Ana', 'pagando', 'Mesa 3', 'livre'])->assertSee('1 aberta de 3');
});

test('two waiters opening the same table end up on the same code', function (): void {
    [$first, $second] = [($this->detail)(), ($this->detail)()];
    $first->call('open');
    $second->call('open')->assertSee('já está aberta')->assertSee(TableSession::query()->sole()->pin);

    expect(TableSession::query()->count())->toBe(1);
});

test('a new code replaces the old one', function (): void {
    $session = House::open();
    $oldPin = $session->pin;

    ($this->detail)()->call('renewPin', $session->id)->assertSee($session->refresh()->pin)->assertDontSee($oldPin);
});

test('a removed device does not order anymore', function (): void {
    $session = House::open();
    $ana = House::guest($session, 'Ana');
    ($this->detail)()->assertSee('Ana')->call('removeGuest', $session->id, $ana->id)->assertSee('Ninguém entrou ainda');

    expect(fn () => House::order($ana->refresh(), ['Caipirinha' => 1]))->toThrow(BusinessRuleException::class, 'saiu da comanda');
});

test('the order of the waiter is born without owner and shows on the tab', function (): void {
    $session = House::open();
    House::guest($session, 'Ana');
    $beer = House::item('Chope');

    ($this->entry)()
        ->call('add', $beer->id)->assertSee('Tamanho')
        ->set("choices.{$beer->id}", ['0' => (string) House::option('500 ml')])
        ->set("quantities.{$beer->id}", '3')
        ->call('add', $beer->id)
        ->call('changeQuantity', 0, 2)
        ->assertSee('R$ 36,00')
        ->call('send')
        ->assertRedirect(route('floor.tables.show', House::table()->id));

    expect(OrderItem::query()->pluck('guest_id')->all())->toBe([null, null])
        ->and(OrderItem::query()->first()?->options)->toBe(['500 ml'])
        ->and(Order::query()->sole()->user_id)->toBe(House::staff(StaffRoleEnum::Waiter)->id);
    ($this->detail)()->assertSee('Chope')->assertSee('sem dono');
});

test('an order for a tab that closed meanwhile is refused and keeps the lines', function (): void {
    $session = House::open();
    $entry = ($this->entry)()->call('add', House::item('Caipirinha')->id);
    ($this->detail)()->call('close', $session->id);
    House::open();

    $entry->call('send')->assertSee('A comanda fechou')->assertSee('Caipirinha');
    expect(Order::query()->count())->toBe(0);
});

test('a free table takes no order', function (): void {
    ($this->entry)()->assertSee('A mesa está livre')->call('add', House::item('Caipirinha')->id)->call('send');

    expect(Order::query()->count())->toBe(0);
});

test('an item is canceled one unit at a time, with a reason', function (): void {
    $session = House::open();
    House::orderForTable($session, ['Batata frita' => 2]);
    $itemId = OrderItem::query()->min('id');

    ($this->detail)()
        ->call('cancelItem', $itemId)->assertSee('motivo')
        ->set("reasons.item-{$itemId}", 'Veio queimada')->call('cancelItem', $itemId)
        ->assertSee('Veio queimada')->assertSee('R$ 24,00');

    expect(OrderItem::query()->where('status', ItemStatusEnum::Canceled)->count())->toBe(1);
});

test('a table without consumption closes, and one with a debt does not', function (): void {
    $session = House::open();
    $detail = ($this->detail)()->assertSee('Fechar mesa sem consumo');
    House::orderForTable($session, ['Batata frita' => 1]);

    $detail->call('close', $session->id)->assertSee('Ainda falta pagar')->assertDontSee('Fechar mesa sem consumo');
    expect($session->refresh()->status)->toBe(SessionStatusEnum::Open);

    $empty = House::open(2);
    ($this->detail)(2)->call('close', $empty->id)->assertRedirect(route('floor.tables'));
    expect($empty->refresh()->status)->toBe(SessionStatusEnum::Closed);
});

test('an archived table has no screen', function (): void {
    House::table()->update(['is_active' => false]);

    $this->get(route('floor.tables.show', House::table()->id))->assertNotFound();
    $this->get(route('floor.tables.order', House::table()->id))->assertNotFound();
});
