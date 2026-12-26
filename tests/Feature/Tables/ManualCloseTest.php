<?php

declare(strict_types=1);

use App\Domain\BusinessRuleException;
use App\Domain\SessionStatusEnum;
use App\Domain\StaffRoleEnum;
use App\Gateways\Payments\FakeModeEnum;
use App\Models\OrderItem;
use App\Services\Orders\OrderService;
use App\Services\Payments\PaymentService;
use App\Services\Tables\TableSessionService;
use Tests\Support\House;

beforeEach(function (): void {
    House::build();
    $this->tables = app(TableSessionService::class);
    $this->waiter = House::staff(StaffRoleEnum::Waiter);
    $this->session = House::open();
    $this->ana = House::guest($this->session, 'Ana');
});

test('an empty tab, or one with everything canceled, is closed by hand', function (bool $hasCanceledItem): void {
    if ($hasCanceledItem) {
        $item = House::order($this->ana, ['Caipirinha' => 1])->items()->sole();
        app(OrderService::class)->cancelItem($item->id, $this->waiter, 'Foram embora');
    }
    $this->tables->close($this->session->id, $this->waiter);

    expect($this->session->refresh()->only('status', 'closed_by', 'total_cents', 'paid_cents'))
        ->toBe(['status' => SessionStatusEnum::Closed, 'closed_by' => $this->waiter->id, 'total_cents' => 0, 'paid_cents' => 0])
        ->and(House::open()->id)->not->toBe($this->session->id)
        ->and(fn () => $this->tables->close($this->session->id, $this->waiter))->toThrow(BusinessRuleException::class, 'A comanda fechou');
})->with([false, true]);

test('a tab with something due, being paid or being refunded is not closed by hand', function (): void {
    House::order($this->ana, ['Caipirinha' => 1]);
    expect(fn () => $this->tables->close($this->session->id, $this->waiter))->toThrow(BusinessRuleException::class, 'Ainda falta pagar R$ 22,00');

    $payment = House::pix($this->ana);
    expect(fn () => $this->tables->close($this->session->id, $this->waiter))->toThrow(BusinessRuleException::class, 'em andamento');

    House::order($this->ana, ['Suco de laranja' => 1]);
    House::approve($payment);
    House::provider(FakeModeEnum::RefundDown);
    app(PaymentService::class)->refund($payment, $this->waiter, 'Engano');
    app(OrderService::class)->cancelItem(OrderItem::query()->where('name', 'Suco de laranja')->sole()->id, $this->waiter, 'Engano');
    expect(fn () => $this->tables->close($this->session->id, $this->waiter))->toThrow(BusinessRuleException::class, 'em andamento');
});

test('the waiter removes a device of this tab only, and what it ordered stays on the bill', function (): void {
    House::order($this->ana, ['Caipirinha' => 1]);
    $neighbor = House::guest(House::open(2), 'Caio');
    $this->tables->removeGuest($this->session->id, $neighbor->id);
    $this->tables->removeGuest($this->session->id, $this->ana->id);

    expect($neighbor->refresh()->revoked_at)->toBeNull()
        ->and(House::bill($this->session)->dueCents)->toBe(2200)
        ->and(fn () => House::pix($this->ana))->toThrow(BusinessRuleException::class, 'saiu da comanda')
        ->and(fn () => House::order($this->ana, ['Caipirinha' => 1]))->toThrow(BusinessRuleException::class, 'saiu da comanda');
});

test('removing a device changes the code: the old one is refused and the others stay', function (): void {
    $bia = House::guest($this->session, 'Bia');
    $oldPin = $this->session->refresh()->pin;
    $this->tables->removeGuest($this->session->id, House::guest(House::open(2), 'Caio')->id);
    expect($this->session->refresh()->pin)->toBe($oldPin);

    $this->tables->removeGuest($this->session->id, $this->ana->id);
    House::order($bia, ['Caipirinha' => 1]);

    expect(fn () => $this->tables->join(House::table(), $oldPin, 'Ana 2'))->toThrow(BusinessRuleException::class, 'Código errado')
        ->and($this->tables->join(House::table(), $this->session->refresh()->pin, 'Davi'))->toHaveLength(64)
        ->and($bia->refresh()->revoked_at)->toBeNull()
        ->and(House::bill($this->session)->dueCents)->toBe(2200);
});
