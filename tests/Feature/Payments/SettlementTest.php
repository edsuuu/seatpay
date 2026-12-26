<?php

declare(strict_types=1);

use App\Domain\BusinessRuleException;
use App\Domain\PaymentStatusEnum;
use App\Domain\PaymentTarget;
use App\Domain\SessionStatusEnum;
use App\Domain\StaffRoleEnum;
use App\Gateways\Payments\FakeGateway;
use App\Gateways\Payments\FakeModeEnum;
use App\Models\FakeCharge;
use App\Models\Payment;
use App\Services\Bill\BillService;
use App\Services\Closing\DayClosingService;
use App\Services\Payments\PaymentService;
use Illuminate\Console\Scheduling\Schedule;
use Tests\Support\House;
use Tests\Support\Invariants;

beforeEach(function (): void {
    House::build();
    $this->payments = app(PaymentService::class);
    $this->session = House::open();
    $this->ana = House::guest($this->session, 'Ana');
    $this->caio = House::guest($this->session, 'Caio');
    $this->cashier = House::staff(StaffRoleEnum::Cashier);
    House::order($this->ana, ['Batata frita' => 1]);
    House::order($this->caio, ['Caipirinha' => 1]);
});

afterEach(function (): void {
    expect(Invariants::violations())->toBe([]);
});

test('a declined payment gives everything back, and the next one pays', function (): void {
    $split = app(BillService::class)->split($this->session->id, 2);
    House::order($this->ana, ['Suco de laranja' => 1]);
    $payment = House::pix($this->ana);
    app(FakeGateway::class)->decline((string) $payment->provider_charge_id);

    expect($payment->refresh()->status)->toBe(PaymentStatusEnum::Declined)
        ->and($split->shares()->whereNull('payment_id')->count())->toBe(2)
        ->and(House::bill($this->session)->dueCents)->toBe(5600);

    House::approve(House::pix($this->caio));
    expect($this->session->refresh()->status)->toBe(SessionStatusEnum::Closed);
});

test('who started the payment, or the cashier, cancels it at the provider and then here', function (): void {
    $payment = House::pix($this->ana);
    expect(fn () => $this->payments->cancel($payment, $this->caio))->toThrow(BusinessRuleException::class, 'Só quem iniciou');

    $this->payments->cancel($payment, $this->ana);
    expect([$payment->refresh()->status, $payment->canceled_by])->toBe([PaymentStatusEnum::Canceled, null])
        ->and(FakeCharge::query()->sole()->status)->toBe(PaymentStatusEnum::Canceled)
        ->and(House::bill($this->session)->dueCents)->toBe(4600)
        ->and(fn () => $this->payments->cancel($payment, $this->ana))->toThrow(BusinessRuleException::class, 'já terminou');

    $second = $this->payments->cancel(House::pix($this->ana), $this->cashier);
    expect($second->canceled_by)->toBe($this->cashier->id)
        ->and(House::receive($this->session)->amount_cents)->toBe(4600);
});

test('with the provider down nothing is canceled nor released', function (): void {
    $payment = House::pix($this->ana);
    House::provider(FakeModeEnum::Down);

    expect(fn () => $this->payments->cancel($payment, $this->cashier))->toThrow(RuntimeException::class)
        ->and($payment->refresh()->status)->toBe(PaymentStatusEnum::Pending)
        ->and(House::bill($this->session)->inProgressCents)->toBe(4600);
});

test('a Pix paid right before the cancellation counts as paid', function (): void {
    $payment = House::pix($this->ana);
    FakeCharge::query()->update(['status' => PaymentStatusEnum::Approved]);

    expect($this->payments->cancel($payment, $this->ana)->status)->toBe(PaymentStatusEnum::Approved)
        ->and($this->session->refresh()->status)->toBe(SessionStatusEnum::Closed);
});

test('an expired payment is only released after the provider confirms', function (): void {
    $payment = House::pix($this->ana);
    $this->travel(11)->minutes();
    House::provider(FakeModeEnum::Down);
    expect($this->payments->reconcile())->toBe(1)
        ->and($payment->refresh()->status)->toBe(PaymentStatusEnum::Pending)
        ->and(House::bill($this->session)->dueCents)->toBe(0);

    House::provider(null);
    $this->payments->syncOverdue($this->session);
    expect($payment->refresh()->status)->toBe(PaymentStatusEnum::Expired)
        ->and(FakeCharge::query()->sole()->status)->toBe(PaymentStatusEnum::Canceled)
        ->and(House::bill($this->session)->dueCents)->toBe(4600);
});

test('a Pix paid in the last second is not lost when it expires here', function (): void {
    $payment = House::pix($this->ana);
    FakeCharge::query()->update(['status' => PaymentStatusEnum::Approved]);
    $this->travel(11)->minutes();

    expect($this->payments->sync($payment)->status)->toBe(PaymentStatusEnum::Approved);
});

test('a charge whose answer was lost is found by the reference, and there is only one', function (): void {
    House::provider(FakeModeEnum::DropResponse);
    expect(fn () => House::pix($this->ana))->toThrow(RuntimeException::class);
    $payment = Payment::query()->sole();
    expect($payment->provider_charge_id)->toBeNull();

    $this->payments->sync($payment);
    expect($payment->refresh()->provider_charge_id)->toBe(FakeCharge::query()->sole()->id)
        ->and($payment->pix_code)->not->toBeNull();
});

test('a notice about a charge whose answer was lost finds the payment', function (): void {
    House::provider(FakeModeEnum::DropResponse);
    expect(fn () => House::pix($this->ana))->toThrow(RuntimeException::class);
    app(FakeGateway::class)->approve(FakeCharge::query()->sole()->id);

    expect(Payment::query()->sole()->status)->toBe(PaymentStatusEnum::Approved);
});

test('a charge the provider never saw is created again, and after a minute the payment is released', function (): void {
    House::provider(FakeModeEnum::Down);
    expect(fn () => House::pix($this->ana, PaymentTarget::stub($this->ana->id)))->toThrow(RuntimeException::class)
        ->and(fn () => House::pix($this->caio, PaymentTarget::stub($this->caio->id)))->toThrow(RuntimeException::class);
    [$first, $second] = Payment::query()->orderBy('id')->get()->all();

    House::provider(null);
    expect($this->payments->sync($first)->provider_charge_id)->not->toBeNull();

    $this->travel(61)->seconds();
    $this->payments->reconcile();
    expect([$first->refresh()->status, $second->refresh()->status])->toBe([PaymentStatusEnum::Pending, PaymentStatusEnum::Canceled])
        ->and(House::bill($this->session)->dueCents)->toBe(2200);
});

test('canceling a payment whose charge is still on the way kills the charge too', function (): void {
    House::provider(FakeModeEnum::Down);
    expect(fn () => House::pix($this->ana))->toThrow(RuntimeException::class);
    House::provider(null);
    $payment = $this->payments->cancel(Payment::query()->sole(), $this->ana);

    expect($payment->status)->toBe(PaymentStatusEnum::Canceled)
        ->and(app(FakeGateway::class)->createPixCharge($payment->reference, 4600, now()->toImmutable())->status)->toBe(PaymentStatusEnum::Canceled);
});

test('repeating the token of a finished payment does not create another charge', function (): void {
    $payment = $this->payments->startTable($this->ana, 'token', 4600);
    $this->payments->cancel($payment, $this->ana);

    expect($this->payments->startTable($this->ana, 'token', 4600)->status)->toBe(PaymentStatusEnum::Canceled)
        ->and(FakeCharge::query()->count())->toBe(1);
});

test('a refund holds the units until the provider confirms, then they are due again', function (): void {
    $payment = House::approve(House::pix($this->ana, PaymentTarget::stub($this->ana->id)));
    House::provider(FakeModeEnum::RefundDown);
    $this->payments->refund($payment, $this->cashier, 'Pagou o item errado');
    $bill = House::bill($this->session);
    expect([$payment->refresh()->status, $bill->inProgressCents, $bill->paidCents, $bill->dueCents])->toBe([PaymentStatusEnum::Refunding, 2400, 0, 2200])
        ->and(FakeCharge::query()->sole()->status)->toBe(PaymentStatusEnum::Approved)
        ->and(fn () => $this->payments->refund($payment, $this->cashier, 'De novo'))->toThrow(BusinessRuleException::class, 'já está em estorno');

    expect($this->payments->reconcile())->toBe(1);
    House::provider(null);
    $this->artisan('seatpay:reconcile')->expectsOutput('Ainda em aberto: 0')->assertSuccessful();

    expect([$payment->refresh()->status, $payment->refund_reason, $payment->refunded_by])->toBe([PaymentStatusEnum::Refunded, 'Pagou o item errado', $this->cashier->id])
        ->and($payment->refunded_at)->not->toBeNull()
        ->and(FakeCharge::query()->sole()->status)->toBe(PaymentStatusEnum::Refunded)
        ->and(House::bill($this->session)->dueCents)->toBe(4600)
        ->and($this->payments->sync($payment)->status)->toBe(PaymentStatusEnum::Refunded);
});

test('cash goes back in one step', function (): void {
    $share = app(BillService::class)->split($this->session->id, 2)->shares()->firstOrFail();
    $payment = House::receive($this->session, PaymentTarget::share($share->id));
    $this->payments->refund($payment, $this->cashier, 'Parte errada');

    expect($payment->refresh()->status)->toBe(PaymentStatusEnum::Refunded)
        ->and($share->refresh()->payment_id)->toBeNull()
        ->and(fn () => $this->payments->refund($payment, $this->cashier, ''))->toThrow(BusinessRuleException::class, 'motivo');
});

test('a pending payment is not refunded', function (): void {
    $payment = House::pix($this->ana);

    expect(fn () => $this->payments->refund($payment, $this->cashier, 'Engano'))->toThrow(BusinessRuleException::class, 'não foi aprovado');
});

test('refund first, last approval after: the tab stays open with the units back', function (): void {
    $refunded = House::approve(House::pix($this->ana, PaymentTarget::stub($this->ana->id)));
    $last = House::pix($this->caio);
    House::provider(FakeModeEnum::RefundDown);
    $this->payments->refund($refunded, $this->cashier, 'Engano');
    House::approve($last);
    expect($last->refresh()->status)->toBe(PaymentStatusEnum::Approved)
        ->and($this->session->refresh()->status)->toBe(SessionStatusEnum::Open);

    House::provider(null);
    $this->payments->reconcile();
    expect($this->session->refresh()->status)->toBe(SessionStatusEnum::Open)
        ->and(House::bill($this->session)->stubs)->toBe([$this->ana->id => 2400]);
});

test('last approval first, refund after: refused before the provider hears of it', function (): void {
    $payment = House::approve(House::pix($this->ana, PaymentTarget::stub($this->ana->id)));
    House::approve(House::pix($this->caio));

    expect(fn () => $this->payments->refund($payment, $this->cashier, 'Engano'))->toThrow(BusinessRuleException::class, 'A comanda fechou')
        ->and($payment->refresh()->status)->toBe(PaymentStatusEnum::Approved)
        ->and(FakeCharge::query()->where('status', PaymentStatusEnum::Approved)->count())->toBe(2);
});

test('an approval after the cancellation is refunded by itself, without touching the units', function (): void {
    $payment = $this->payments->cancel(House::pix($this->ana), $this->ana);
    House::provider(FakeModeEnum::ApproveAfterCancel);
    House::approve($payment);

    expect($payment->refresh()->status)->toBe(PaymentStatusEnum::Refunded)
        ->and($payment->late_approved_at)->not->toBeNull()
        ->and(FakeCharge::query()->sole()->status)->toBe(PaymentStatusEnum::Refunded)
        ->and(House::bill($this->session)->dueCents)->toBe(4600);
});

test('a late approval is refunded even with the tab and the day closed', function (bool $isDayClosed): void {
    $late = $this->payments->cancel(House::pix($this->ana), $this->ana);
    $paid = House::receive($this->session);
    if ($isDayClosed) {
        app(DayClosingService::class)->close($this->cashier);
    }
    $before = $this->session->refresh()->only('status', 'total_cents', 'paid_cents', 'day_closing_id');

    // O provedor aprova fora de hora e, no primeiro pedido, não devolve.
    FakeCharge::query()->update(['status' => PaymentStatusEnum::Approved]);
    House::provider(FakeModeEnum::RefundDown);
    $this->payments->sync($late);
    expect($late->refresh()->status)->toBe(PaymentStatusEnum::Refunding)
        ->and($late->late_approved_at)->not->toBeNull()
        ->and(Invariants::violations())->toBe([])
        ->and(fn () => app(DayClosingService::class)->close($this->cashier))->toThrow(BusinessRuleException::class, 'Mesa 1 tem estorno em curso');

    House::provider(null);
    $this->payments->reconcile();
    expect($late->refresh()->status)->toBe(PaymentStatusEnum::Refunded)
        ->and($this->session->refresh()->only('status', 'total_cents', 'paid_cents', 'day_closing_id'))->toBe($before)
        ->and($paid->items()->count())->toBe(2);
})->with(['tab closed' => false, 'day closed' => true]);

test('reconciliation runs every minute', function (): void {
    $event = collect(app(Schedule::class)->events())->sole(fn ($event): bool => str_contains((string) $event->command, 'seatpay:reconcile'));

    expect($event->expression)->toBe('* * * * *')->and($event->withoutOverlapping)->toBeTrue();
});
