<?php

declare(strict_types=1);

use App\Domain\BusinessRuleException;
use App\Domain\PaymentStatusEnum;
use App\Domain\SessionStatusEnum;
use App\Gateways\Payments\FakeGateway;
use App\Livewire\Guest\Stubs;
use App\Livewire\Guest\Tab;
use App\Livewire\Simulator\Pix;
use App\Models\FakeCharge;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\Bill\BillService;
use App\Services\Payments\PaymentService;
use Illuminate\Http\Request;
use Livewire\Livewire;
use Tests\Support\House;

beforeEach(function (): void {
    House::build();
    $this->session = House::open();
    $this->secret = House::secret($this->session, 'Ana');
    $this->guest = House::guestOf($this->secret);
    House::order($this->guest, ['Batata frita' => 1, 'Caipirinha' => 2]);
    $this->payments = app(PaymentService::class);
    $this->gateway = app(FakeGateway::class);
    $this->send = fn (Request $notice, array $server = []) => $this->call(
        'POST', $notice->getRequestUri(), server: [...$notice->server->all(), ...$server], content: $notice->getContent(),
    );
});

test('paying the whole table closes the tab and frees the table', function (): void {
    Livewire::withCookie('seatpay_guest', $this->secret)->test(Stubs::class, ['qrToken' => House::table()->qr_token])
        ->assertSee('Pagar a mesa toda, R$ 68,00')
        ->call('payTable', 6800)
        ->assertSee('Pagamento simulado')
        ->assertSeeHtml('<svg');

    $chargeId = (string) Payment::query()->sole()->provider_charge_id;
    Livewire::test(Pix::class, ['chargeId' => $chargeId])->assertSee('R$ 68,00')->call('approve')->assertSee('pago');

    $session = $this->session->refresh();
    expect($session->status)->toBe(SessionStatusEnum::Closed)
        ->and([$session->total_cents, $session->paid_cents, $session->open_table_id])->toBe([6800, 6800, null])
        ->and(PaymentEvent::query()->sole()->processed_at)->not->toBeNull();

    Livewire::withCookie('seatpay_guest', $this->secret)->test(Tab::class, ['qrToken' => House::table()->qr_token])
        ->assertSeeHtml('data-testid="paid-stamp"')
        ->assertDontSee('Enviar pedido');

    expect(House::open()->id)->not->toBe($session->id)
        ->and(fn () => House::order($this->guest, ['Caipirinha' => 1]))->toThrow(BusinessRuleException::class, 'A comanda fechou');
});

test('the same payment token gives the same payment, and with another amount is refused', function (): void {
    $first = $this->payments->startTable($this->guest, 'token', 6800);
    $again = $this->payments->startTable($this->guest, 'token', 6800);

    expect($again->id)->toBe($first->id)
        ->and(FakeCharge::query()->count())->toBe(1)
        ->and(fn () => $this->payments->startTable($this->guest, 'token', 100))->toThrow(BusinessRuleException::class, 'já foi iniciado')
        ->and(Payment::query()->count())->toBe(1);
});

test('two guests never pay the same units', function (): void {
    $this->payments->startTable($this->guest, 'one', 6800);
    $friend = House::guest($this->session, 'Caio');

    expect(fn () => $this->payments->startTable($friend, 'two', 6800))->toThrow(BusinessRuleException::class, 'Não há nada em aberto')
        ->and(Payment::query()->count())->toBe(1);
});

test('no payment is born when the bill changed since the screen was drawn', function (): void {
    House::order(House::guest($this->session, 'Caio'), ['Suco de laranja' => 1]);

    expect(fn () => $this->payments->startTable($this->guest, 'token', 6800))->toThrow(BusinessRuleException::class, 'A conta mudou')
        ->and(Payment::query()->count())->toBe(0);
});

test('an order placed while someone pays keeps the tab open with the new item due', function (): void {
    $payment = $this->payments->startTable($this->guest, 'token', 6800);
    House::order($this->guest, ['Suco de laranja' => 1]);
    $this->gateway->approve((string) $payment->provider_charge_id);

    $summary = app(BillService::class)->summary($this->session);
    expect($this->session->refresh()->status)->toBe(SessionStatusEnum::Open)
        ->and([$summary->paidCents, $summary->dueCents])->toBe([6800, 1000]);
});

test('a notice is a trigger: the state comes from the provider', function (): void {
    $payment = $this->payments->startTable($this->guest, 'token', 6800);

    ($this->send)($this->gateway->signedNotice((string) $payment->provider_charge_id, 'early'))->assertNoContent();

    expect($payment->refresh()->status)->toBe(PaymentStatusEnum::Pending);
});

test('a repeated notice is applied once', function (): void {
    $payment = $this->payments->startTable($this->guest, 'token', 6800);
    FakeCharge::query()->update(['status' => PaymentStatusEnum::Approved]);

    foreach (['same', 'same', 'other'] as $eventId) {
        ($this->send)($this->gateway->signedNotice((string) $payment->provider_charge_id, $eventId))->assertNoContent();
    }

    expect($payment->refresh()->status)->toBe(PaymentStatusEnum::Approved)
        ->and(PaymentEvent::query()->whereNotNull('processed_at')->count())->toBe(2)
        ->and($this->session->refresh()->paid_cents)->toBe(6800);
});

test('a wrong or expired signature gets 401 and changes nothing', function (): void {
    $payment = $this->payments->startTable($this->guest, 'token', 6800);
    FakeCharge::query()->update(['status' => PaymentStatusEnum::Approved]);
    $notice = $this->gateway->signedNotice((string) $payment->provider_charge_id, 'event');

    ($this->send)($notice, ['HTTP_X_SIGNATURE' => 't='.now()->getTimestamp().',v1='.str_repeat('0', 64)])->assertUnauthorized();
    ($this->send)($notice, ['HTTP_X_SIGNATURE' => ''])->assertUnauthorized();
    $this->travel(301)->seconds();
    ($this->send)($notice)->assertUnauthorized();

    expect($payment->refresh()->status)->toBe(PaymentStatusEnum::Pending)
        ->and(PaymentEvent::query()->count())->toBe(0);
});

test('a notice about an unknown charge is not marked as done, so the provider sends it again', function (): void {
    ($this->send)($this->gateway->signedNotice('unknown', 'event'))->assertNotFound();

    expect(PaymentEvent::query()->sole()->processed_at)->toBeNull();
});

test('a charge with another amount is never applied', function (): void {
    $payment = $this->payments->startTable($this->guest, 'token', 6800);
    FakeCharge::query()->update(['status' => PaymentStatusEnum::Approved, 'amount_cents' => 1]);

    expect(fn () => $this->payments->sync($payment))->toThrow(RuntimeException::class)
        ->and($payment->refresh()->status)->toBe(PaymentStatusEnum::Pending);
});
