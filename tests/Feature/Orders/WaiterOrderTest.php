<?php

declare(strict_types=1);

use App\Domain\BusinessRuleException;
use App\Domain\ItemStatusEnum;
use App\Domain\PaymentTarget;
use App\Domain\SessionStatusEnum;
use App\Domain\StaffRoleEnum;
use App\Models\BillShare;
use App\Models\BillSplit;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Bill\BillService;
use App\Services\Orders\OrderService;
use Tests\Support\House;
use Tests\Support\Invariants;

beforeEach(function (): void {
    House::build();
    $this->session = House::open();
    $this->ana = House::guest($this->session, 'Ana');
    $this->cancel = fn (string $name): OrderItem => app(OrderService::class)->cancelItem(
        OrderItem::query()->where('name', $name)->where('status', '!=', ItemStatusEnum::Canceled)->firstOrFail()->id,
        House::staff(StaffRoleEnum::Waiter),
        'Pedido errado',
    );
    $this->shares = fn (): array => BillShare::query()->orderBy('id')->pluck('amount_cents')->all();
});

afterEach(function (): void {
    expect(Invariants::violations())->toBe([]);
});

test('what the waiter orders belongs to the table, goes to each station and is not repeated', function (): void {
    $order = House::orderForTable($this->session, ['Batata frita' => 2, 'Caipirinha' => 1], 'token');
    $again = House::orderForTable($this->session, ['Batata frita' => 2, 'Caipirinha' => 1], 'token');

    expect($again->id)->toBe($order->id)
        ->and($order->user_id)->toBe(House::staff(StaffRoleEnum::Waiter)->id)
        ->and($order->items()->whereNull('guest_id')->count())->toBe(3)
        ->and($order->items()->where('station_id', House::station('bar')->id)->count())->toBe(1)
        ->and(House::bill($this->session)->stubs)->toBe([0 => 7000])
        ->and(fn () => House::orderForTable($this->session, ['Caipirinha' => 1], 'token'))->toThrow(BusinessRuleException::class, 'já foi enviado');
});

test('the waiter follows the same menu rules as the guest', function (): void {
    House::item('Caipirinha')->update(['is_available' => false]);

    expect(fn () => House::orderForTable($this->session, ['Batata frita' => 1, 'Caipirinha' => 1]))->toThrow(BusinessRuleException::class, 'Caipirinha esgotou')
        ->and(fn () => House::orderForTable($this->session, ['Sanduíche de pernil' => 1]))->toThrow(BusinessRuleException::class, 'Escolha Pão')
        ->and(fn () => House::orderForTable($this->session, ['Batata frita' => 0]))->toThrow(BusinessRuleException::class)
        ->and(fn () => House::orderForTable($this->session, []))->toThrow(BusinessRuleException::class, 'ao menos um item')
        ->and(Order::query()->count())->toBe(0);
});

test('canceling a free unit lowers the total and records who and why', function (): void {
    House::order($this->ana, ['Batata frita' => 1, 'Caipirinha' => 1]);
    $item = ($this->cancel)('Caipirinha');

    expect($item->status)->toBe(ItemStatusEnum::Canceled)
        ->and([$item->cancel_reason, $item->canceled_by])->toBe(['Pedido errado', House::staff(StaffRoleEnum::Waiter)->id])
        ->and(House::bill($this->session)->totalCents)->toBe(2400)
        ->and(fn () => app(OrderService::class)->cancelItem($item->id, House::staff(StaffRoleEnum::Waiter), 'De novo'))->toThrow(BusinessRuleException::class, 'já estava cancelado')
        ->and(fn () => app(OrderService::class)->cancelItem($item->id, House::staff(StaffRoleEnum::Waiter), ' '))->toThrow(BusinessRuleException::class, 'motivo');
});

test('a unit being paid or paid is not canceled', function (): void {
    House::order($this->ana, ['Batata frita' => 1]);
    $payment = House::pix($this->ana);
    expect(fn () => ($this->cancel)('Batata frita'))->toThrow(BusinessRuleException::class, 'em pagamento');

    House::order($this->ana, ['Caipirinha' => 1]);
    House::approve($payment);
    expect(fn () => ($this->cancel)('Batata frita'))->toThrow(BusinessRuleException::class, 'já foi pago');
});

test('canceling inside a split takes the price out of the open shares', function (): void {
    House::order($this->ana, ['Batata frita' => 1, 'Caipirinha' => 1, 'Suco de laranja' => 1]);
    app(BillService::class)->split($this->session->id, 3);
    House::receive($this->session, PaymentTarget::share(BillShare::query()->orderBy('id')->firstOrFail()->id));
    ($this->cancel)('Suco de laranja');

    // 56,00 em 18,67 + 18,67 + 18,66; paga a primeira, os 10,00 saem das outras duas.
    expect(($this->shares)())->toBe([1867, 1367, 1366]);
});

test('open shares that do not cover the unit refuse the cancellation', function (): void {
    House::order($this->ana, ['Bolinho de feijoada' => 1, 'Suco de laranja' => 1]);
    app(BillService::class)->split($this->session->id, 2);
    House::receive($this->session, PaymentTarget::share(BillShare::query()->orderBy('id')->firstOrFail()->id));

    expect(fn () => ($this->cancel)('Bolinho de feijoada'))->toThrow(BusinessRuleException::class, 'não cobrem')
        ->and(($this->shares)())->toBe([1900, 1900]);
});

test('a unit worth exactly the open shares erases them and the tab closes', function (): void {
    House::order($this->ana, ['Suco de laranja' => 2]);
    app(BillService::class)->split($this->session->id, 2);
    House::receive($this->session, PaymentTarget::share(BillShare::query()->orderBy('id')->firstOrFail()->id));
    ($this->cancel)('Suco de laranja');

    expect(($this->shares)())->toBe([1000])
        ->and($this->session->refresh()->status)->toBe(SessionStatusEnum::Closed)
        ->and($this->session->paid_cents)->toBe(1000);
});

test('fewer cents than open shares leave one share per cent', function (): void {
    House::order($this->ana, ['Suco de laranja' => 1, 'Caipirinha' => 1]);
    OrderItem::query()->where('name', 'Suco de laranja')->update(['price_cents' => 2]);
    app(BillService::class)->split($this->session->id, 5);
    ($this->cancel)('Caipirinha');

    expect(($this->shares)())->toBe([1, 1]);
});

test('canceling every unit undoes the split and does not close the tab by itself', function (): void {
    House::order($this->ana, ['Suco de laranja' => 2]);
    app(BillService::class)->split($this->session->id, 3);
    ($this->cancel)('Suco de laranja');
    ($this->cancel)('Suco de laranja');

    expect(BillSplit::query()->count() + BillShare::query()->count())->toBe(0)
        ->and($this->session->refresh()->status)->toBe(SessionStatusEnum::Open);
});

test('canceling the last unpaid unit closes the tab and frees the table', function (): void {
    House::order($this->ana, ['Batata frita' => 1, 'Caipirinha' => 1]);
    $payment = House::pix($this->ana);
    House::order($this->ana, ['Suco de laranja' => 1]);
    House::approve($payment);
    expect($this->session->refresh()->status)->toBe(SessionStatusEnum::Open);

    ($this->cancel)('Suco de laranja');

    expect($this->session->refresh()->status)->toBe(SessionStatusEnum::Closed)
        ->and([$this->session->total_cents, $this->session->paid_cents, $this->session->open_table_id])->toBe([4600, 4600, null])
        ->and(House::open()->id)->not->toBe($this->session->id);
});
