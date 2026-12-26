<?php

declare(strict_types=1);

use App\Domain\BusinessRuleException;
use App\Domain\PaymentMethodEnum;
use App\Domain\PaymentStatusEnum;
use App\Domain\PaymentTarget;
use App\Domain\SessionStatusEnum;
use App\Domain\StaffRoleEnum;
use App\Models\FakeCharge;
use App\Models\Payment;
use App\Services\Bill\BillService;
use App\Services\Payments\PaymentService;
use Tests\Support\House;
use Tests\Support\Invariants;

beforeEach(function (): void {
    House::build();
    $this->payments = app(PaymentService::class);
    $this->session = House::open();
    $this->ana = House::guest($this->session, 'Ana');
    $this->caio = House::guest($this->session, 'Caio');
    House::order($this->ana, ['Batata frita' => 1]);
    House::order($this->caio, ['Caipirinha' => 1]);
    House::orderForTable($this->session, ['Suco de laranja' => 1]);
});

afterEach(function (): void {
    expect(Invariants::violations())->toBe([]);
});

test('each guest pays exactly the own stub, and the rest of the table closes the tab', function (): void {
    $payment = House::approve(House::pix($this->ana, PaymentTarget::stub($this->ana->id)));
    expect([$payment->amount_cents, $payment->status])->toBe([2400, PaymentStatusEnum::Approved])
        ->and(House::bill($this->session)->stubs)->toBe([$this->caio->id => 2200, 0 => 1000]);

    House::approve(House::pix($this->caio, PaymentTarget::stub(null)));
    House::approve(House::pix($this->caio));

    expect($this->session->refresh()->status)->toBe(SessionStatusEnum::Closed)
        ->and($this->session->paid_cents)->toBe(5600);
});

test('shares and later units are paid together by the rest of the table', function (): void {
    $split = app(BillService::class)->split($this->session->id, 3);
    House::order($this->ana, ['Suco de laranja' => 1]);
    $shareId = $split->shares()->orderBy('id')->firstOrFail()->id;
    House::approve(House::pix($this->ana, PaymentTarget::share($shareId)));
    expect(fn () => House::pix($this->caio, PaymentTarget::share($shareId)))->toThrow(BusinessRuleException::class, 'nada em aberto');

    $rest = House::pix($this->caio);
    expect($rest->amount_cents)->toBe(6600 - 1867)->and($rest->items()->count())->toBe(1)->and($rest->shares()->count())->toBe(2);

    House::approve($rest);
    expect($this->session->refresh()->status)->toBe(SessionStatusEnum::Closed);
});

test('a share of another table is not payable', function (): void {
    $neighbor = House::guest(House::open(2), 'Bia');
    $share = app(BillService::class)->split($this->session->id, 2)->shares()->firstOrFail();

    expect(fn () => House::pix($neighbor, PaymentTarget::share($share->id)))->toThrow(BusinessRuleException::class, 'nada em aberto');
});

test('a stub that changed since the screen was drawn gives birth to no payment', function (): void {
    expect(fn () => $this->payments->start($this->ana, PaymentTarget::stub($this->ana->id), 'token', 2300))->toThrow(BusinessRuleException::class, 'A conta mudou')
        ->and(Payment::query()->count())->toBe(0);
});

test('the cashier receives cash and card on the same path, already approved', function (): void {
    $cash = House::receive($this->session, PaymentTarget::stub($this->ana->id));
    $card = House::receive($this->session, method: PaymentMethodEnum::Card);

    expect([$cash->status, $cash->amount_cents, $card->amount_cents])->toBe([PaymentStatusEnum::Approved, 2400, 3200])
        ->and($cash->user_id)->toBe(House::staff(StaffRoleEnum::Cashier)->id)
        ->and(FakeCharge::query()->count())->toBe(0)
        ->and($this->session->refresh()->status)->toBe(SessionStatusEnum::Closed)
        ->and(fn () => House::receive($this->session, method: PaymentMethodEnum::Pix))->toThrow(BusinessRuleException::class, 'maquininha');
});

test('a double tap at the cashier gives the same payment, even if it closed the tab', function (): void {
    $cashier = House::staff(StaffRoleEnum::Cashier);
    $receive = fn (int $cents): Payment => $this->payments->receive($this->session->id, $cashier, PaymentTarget::table(), PaymentMethodEnum::Cash, 'token', $cents);
    $first = $receive(5600);

    expect($receive(5600)->id)->toBe($first->id)
        ->and(fn () => $receive(1))->toThrow(BusinessRuleException::class, 'já foi iniciado')
        ->and(Payment::query()->count())->toBe(1);
});

test('the cashier cannot receive what a guest is paying', function (): void {
    House::pix($this->ana, PaymentTarget::stub($this->ana->id));

    expect(fn () => House::receive($this->session, PaymentTarget::stub($this->ana->id)))->toThrow(BusinessRuleException::class, 'nada em aberto')
        ->and(House::receive($this->session)->amount_cents)->toBe(3200)
        ->and($this->session->refresh()->status)->toBe(SessionStatusEnum::Open);
});
