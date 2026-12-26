<?php

declare(strict_types=1);

use App\Domain\PaymentMethodEnum;
use App\Domain\PaymentStatusEnum;
use App\Domain\PaymentTarget;
use App\Domain\SessionStatusEnum;
use App\Domain\StaffRoleEnum;
use App\Gateways\Payments\FakeModeEnum;
use App\Livewire\Cashier\DayClosing as DayClosingScreen;
use App\Livewire\Cashier\SessionDetail;
use App\Livewire\Cashier\Sessions;
use App\Models\BillShare;
use App\Models\DayClosing;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\TableSession;
use App\Services\Bill\BillService;
use App\Services\Orders\OrderService;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\House;
use Tests\Support\Invariants;

beforeEach(function (): void {
    House::build();
    $this->actingAs(House::staff(StaffRoleEnum::Cashier));
    $this->detail = fn (TableSession $session): Testable => Livewire::test(SessionDetail::class, ['sessionId' => (string) $session->id]);
});

afterEach(function (): void {
    expect(Invariants::violations())->toBe([]);
});

test('the table shows total, paid and due of each open tab', function (): void {
    $session = House::open();
    $ana = House::guest($session, 'Ana');
    House::order($ana, ['Caipirinha' => 1]);
    House::orderForTable($session, ['Batata frita' => 1]);
    House::approve(House::pix($ana, PaymentTarget::stub($ana->id)));
    House::receiveAll(2);

    Livewire::test(Sessions::class)
        ->assertSeeInOrder(['Mesa 1', 'Ana', 'R$ 46,00', 'R$ 22,00', 'R$ 0,00', 'R$ 24,00'])
        ->assertSee('1 comanda')
        ->assertDontSee('Mesa 2');
});

test('the cashier receives a stub, a share and the rest, in cash and by card', function (): void {
    $session = House::open();
    $ana = House::guest($session, 'Ana');
    House::order($ana, ['Caipirinha' => 1]);
    House::orderForTable($session, ['Batata frita' => 1]);
    $detail = ($this->detail)($session)->call('receiveStub', $ana->id, 'cash', 2200);

    app(BillService::class)->split($session->id, 2);
    $detail->call('receiveShare', BillShare::query()->min('id'), 'card', 1200)
        ->call('receiveTable', 'card', 1200)
        ->assertSee('Comanda fechada');

    expect(Payment::query()->orderBy('id')->get()->map(fn (Payment $payment): array => [$payment->method, $payment->amount_cents])->all())->toBe([
        [PaymentMethodEnum::Cash, 2200], [PaymentMethodEnum::Card, 1200], [PaymentMethodEnum::Card, 1200],
    ])->and($session->refresh()->status)->toBe(SessionStatusEnum::Closed);
});

test('a bill that changed, an unknown method and a pix are refused', function (): void {
    $session = House::open();
    House::orderForTable($session, ['Batata frita' => 1]);
    $detail = ($this->detail)($session);
    House::orderForTable($session, ['Caipirinha' => 1]);

    $detail->call('receiveTable', 'cash', 2400)->assertSet('notice', fn (string $notice): bool => $notice !== '')->assertSee('R$ 46,00')
        ->call('receiveTable', 'pix', 4600)->assertSee('receba em dinheiro ou na maquininha')
        ->call('receiveTable', 'cheque', 4600)->assertSee('receba em dinheiro ou na maquininha');

    expect(Payment::query()->count())->toBe(0);
});

test('what a guest is paying by pix is not received at the cashier', function (): void {
    $session = House::open();
    $ana = House::guest($session, 'Ana');
    House::order($ana, ['Caipirinha' => 1]);
    $detail = ($this->detail)($session);
    $pix = House::pix($ana);

    $detail->call('receiveStub', $ana->id, 'cash', 2200)->assertSet('notice', fn (string $notice): bool => $notice !== '');
    House::approve($pix);

    expect(Payment::query()->sole()->status)->toBe(PaymentStatusEnum::Approved)
        ->and($session->refresh()->paid_cents)->toBe(2200);
});

test('the cashier cancels the pix a guest left behind and receives the same item in cash', function (): void {
    $session = House::open();
    $ana = House::guest($session, 'Ana');
    House::order($ana, ['Caipirinha' => 1]);
    $pix = House::pix($ana);

    ($this->detail)($session)
        ->assertSee('esperando o Pix')
        ->call('cancelPayment', $pix->id)->assertSee('cancelado')
        ->call('receiveStub', $ana->id, 'cash', 2200);

    expect($pix->refresh()->status)->toBe(PaymentStatusEnum::Canceled)
        ->and($pix->canceled_by)->toBe(House::staff(StaffRoleEnum::Cashier)->id)
        ->and(OrderItem::query()->sole()->payment?->method)->toBe(PaymentMethodEnum::Cash);
});

test('a refund stays on the way until the provider confirms it', function (): void {
    $session = House::open();
    $ana = House::guest($session, 'Ana');
    House::order($ana, ['Caipirinha' => 1]);
    House::orderForTable($session, ['Batata frita' => 1]);
    $pix = House::approve(House::pix($ana, PaymentTarget::stub($ana->id)));
    House::provider(FakeModeEnum::RefundDown);

    $detail = ($this->detail)($session)
        ->call('refund', $pix->id)->assertSee('Escreva o motivo')
        ->set("reasons.payment-{$pix->id}", 'Pagou errado')->call('refund', $pix->id)
        ->assertSee('em estorno')->assertSee('Pagou errado');
    expect($pix->refresh()->status)->toBe(PaymentStatusEnum::Refunding);

    House::provider(null);
    $detail->call('checkPayment', $pix->id)->assertSee('devolvido');
    expect($pix->refresh()->status)->toBe(PaymentStatusEnum::Refunded)
        ->and(House::bill($session)->dueCents)->toBe(4600);
});

test('a payment of another tab is out of reach', function (): void {
    $neighbor = House::open(2);
    $caio = House::guest($neighbor, 'Caio');
    House::order($caio, ['Caipirinha' => 1]);
    $pix = House::pix($caio);

    ($this->detail)(House::open(1))->call('cancelPayment', $pix->id)->assertSee('não é desta comanda');

    expect($pix->refresh()->status)->toBe(PaymentStatusEnum::Pending);
});

test('the cashier cancels an item with a reason and closes a tab without debt', function (): void {
    $session = House::open();
    House::orderForTable($session, ['Batata frita' => 1]);
    $itemId = OrderItem::query()->sole()->id;

    ($this->detail)($session)
        ->assertDontSee('Fechar a comanda')
        ->set("reasons.item-{$itemId}", 'Lançado na mesa errada')->call('cancelItem', $itemId)
        ->assertSee('Fechar a comanda')
        ->call('close')->assertSee('Comanda fechada');

    expect($session->refresh()->total_cents)->toBe(0);
});

test('the closing screen lists what blocks it, and a tab that closes later enters the next one', function (): void {
    House::receiveAll(1);
    $late = House::open(2);
    House::orderForTable($late, ['Batata frita' => 1]);

    $screen = Livewire::test(DayClosingScreen::class)
        ->assertSee('Mesa 2 está aberta')
        ->call('close')->assertSee('Ainda não dá para fechar o dia');
    expect(DayClosing::query()->count())->toBe(0);

    app(OrderService::class)->cancelItem(OrderItem::query()->where('table_session_id', $late->id)->sole()->id, House::staff(StaffRoleEnum::Cashier), 'Engano');
    ($this->detail)($late)->call('close');
    $third = House::open(3);
    ($this->detail)($third)->call('close');
    $screen->call('$refresh')->assertDontSeeHtml('data-testid="blocker"')->call('close')->assertSee('Fechamento '.DayClosing::query()->sole()->id)->assertSee('R$ 22,00');

    House::receiveAll(2);
    $screen->call('close');
    expect(DayClosing::query()->orderBy('id')->pluck('sessions_count')->all())->toBe([3, 1]);
});

test('the pages open, and an unknown tab does not', function (): void {
    foreach (range(1, 3) as $number) {
        House::open($number);
    }
    House::table(3)->update(['name' => str_repeat('Varanda ', 5)]);

    $this->get(route('cashier.sessions'))->assertOk()->assertSee('3 comandas')->assertSee(mb_trim(str_repeat('Varanda ', 5)));
    $this->get(route('cashier.sessions.show', TableSession::query()->min('id')))->assertOk()->assertSee('Voltar para as comandas');
    $this->get(route('cashier.sessions.show', 999999))->assertNotFound();
});
