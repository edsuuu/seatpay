<?php

declare(strict_types=1);

use App\Domain\ItemStatusEnum;
use App\Domain\PaymentStatusEnum;
use App\Domain\PaymentTarget;
use App\Domain\SessionStatusEnum;
use App\Domain\StaffRoleEnum;
use App\Models\BillSplit;
use App\Models\DayClosing;
use App\Models\FakeCharge;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\TableSession;
use App\Services\Bill\BillService;
use App\Services\Closing\DayClosingService;
use Tests\Support\House;
use Tests\Support\Invariants;
use Tests\Support\Race;

beforeEach(fn () => Race::prepare());
afterEach(fn () => Race::cleanUp());

function sessionWithFourGuests(): TableSession
{
    $session = House::open();
    foreach (['Ana', 'Bia', 'Caio', 'Davi'] as $nickname) {
        House::order(House::guest($session, $nickname), ['Batata frita' => 1, 'Caipirinha' => 1]);
    }

    return $session;
}

function approvedCents(TableSession $session): int
{
    return (int) Payment::query()->where('table_session_id', $session->id)->where('status', PaymentStatusEnum::Approved)->sum('amount_cents');
}

test('ten waiters opening the same table get one session', function (): void {
    expect(Race::run(10, 'open', ['table' => House::table()->id]))->toEqual(['opened' => 1, 'refused' => 9])
        ->and(TableSession::query()->count())->toBe(1);
});

test('40 processes paying the same table charge it once', function (): void {
    $session = sessionWithFourGuests();

    expect(Race::run(40, 'pay', ['session' => $session->id]))->toEqual(['paid' => 1, 'refused' => 39])
        ->and(Payment::query()->count())->toBe(1)
        ->and(approvedCents($session))->toBe(4 * (2400 + 2200))
        ->and($session->refresh()->status)->toBe(SessionStatusEnum::Closed)
        ->and($session->paid_cents)->toBe($session->total_cents)
        ->and(PaymentEvent::query()->whereNull('processed_at')->count())->toBe(0);
});

test('40 processes ordering, paying and repeating notices never charge twice nor leave a unit behind', function (): void {
    $session = sessionWithFourGuests();
    $results = Race::run(40, 'mixed', ['session' => $session->id]);
    $session->refresh();
    $summary = app(BillService::class)->summary($session);

    // Quatro aparelhos para 40 processos: quem acha o carrinho já enviado por outro é recusado e ainda pode pagar.
    $known = ['ordered+paid', 'refused+paid', 'ordered+refused', 'refused+refused', 'paid+ordered', 'paid+refused', 'refused+ordered'];
    expect(array_diff(array_keys($results), $known))->toBe([])
        ->and(Payment::query()->where('status', '!=', PaymentStatusEnum::Approved)->count())->toBe(0)
        ->and($summary->paidCents)->toBe(approvedCents($session))
        ->and($summary->paidCents + $summary->dueCents)->toBe($summary->totalCents)
        ->and((int) OrderItem::query()->sum('price_cents'))->toBe($summary->totalCents)
        ->and(Order::query()->doesntHave('items')->count())->toBe(0);

    foreach (Payment::query()->get() as $payment) {
        expect((int) $payment->items()->sum('price_cents'))->toBe($payment->amount_cents);
    }

    if ($session->status === SessionStatusEnum::Closed) {
        expect($summary->dueCents)->toBe(0)->and($session->paid_cents)->toBe($session->total_cents)->and($session->total_cents)->toBe($summary->totalCents);
    } else {
        expect($summary->dueCents)->toBeGreaterThan(0);
    }

    // Cada pedido muda a conta, e quem ia pagar o valor antigo é recusado: na corrida pode não sobrar um pagamento.
    // Parada a corrida, um último pagamento tem de zerar a conta, se ela já não fechou.
    Race::run(1, 'pay', ['session' => $session->id]);
    expect($session->refresh()->status)->toBe(SessionStatusEnum::Closed)
        ->and(approvedCents($session))->toBe($session->total_cents)
        ->and((int) OrderItem::query()->sum('price_cents'))->toBe($session->total_cents);
});

test('a double tap in 20 processes gives one payment and one charge', function (): void {
    $session = sessionWithFourGuests();

    expect(Race::run(20, 'same-token', ['session' => $session->id, 'cents' => 4 * (2400 + 2200)]))->toEqual(['paid' => 20])
        ->and(Payment::query()->count())->toBe(1)
        ->and(FakeCharge::query()->count())->toBe(1);
});

test('40 wrong codes at once: eight count and the entry is locked', function (): void {
    $session = House::open();

    expect(Race::run(40, 'guess-pin', ['session' => $session->id]))->toEqual(['refused' => 40])
        ->and($session->refresh()->failed_pin_attempts)->toBe(8);
});

test('40 processes touching the same unit give it one owner', function (): void {
    $session = sessionWithFourGuests();
    $item = House::orderForTable($session, ['Suco de laranja' => 1])->items()->sole();

    expect(Race::run(40, 'claim-item', ['session' => $session->id, 'item' => $item->id]))->toEqual(['claimed' => 1, 'refused' => 39])
        ->and($item->refresh()->guest_id)->not->toBeNull();
});

test('40 processes paying the same unit and the same share make one payment of each', function (): void {
    $session = sessionWithFourGuests();
    $share = app(BillService::class)->split($session->id, 3)->shares()->firstOrFail();
    House::orderForTable($session, ['Suco de laranja' => 1]);
    $results = Race::run(40, 'pay-unit-and-share', ['session' => $session->id, 'share' => $share->id]);

    expect(array_sum($results))->toBe(40)
        ->and(array_diff(array_keys($results), ['refused+refused', 'unit+refused', 'refused+unit', 'share+refused', 'refused+share', 'unit+share', 'share+unit']))->toBe([])
        ->and(Payment::query()->pluck('amount_cents')->sort()->values()->all())->toBe([1000, $share->amount_cents])
        ->and(Invariants::violations())->toBe([]);
});

/*
 * O critério 14 inteiro. Um Pix parado segura uma unidade para a comanda não fechar no meio da disputa; no fim ele
 * é pago, o resto também, e a comanda fecha sozinha.
 */
test('40 processes doing everything to the same tab leave no cent out of place', function (): void {
    $session = sessionWithFourGuests();
    $late = House::guest($session, 'Zeca');
    House::order($late, ['Bolinho de feijoada' => 1]);
    $waiting = House::pix($late, PaymentTarget::stub($late->id));

    expect(Race::run(40, 'night', ['session' => $session->id]))->toEqual(['done' => 40])
        ->and(Invariants::violations())->toBe([])
        ->and($session->refresh()->status)->toBe(SessionStatusEnum::Open)
        ->and(PaymentEvent::query()->whereNull('processed_at')->count())->toBe(0)
        ->and(Payment::query()->where('status', PaymentStatusEnum::Refunding)->count())->toBe(0);

    // A disputa só prova algo se tudo aconteceu mesmo. Aprovação tardia é cancelamento seguido de estorno.
    $happened = Payment::query()->pluck('status')->countBy(fn (PaymentStatusEnum $status): string => $status->value);
    expect($happened)->toHaveKeys(['approved', 'declined', 'pending', 'refunded'])
        ->and(Payment::query()->whereNotNull('late_approved_at')->count())->toBeGreaterThan(0)
        ->and(BillSplit::query()->count())->toBeGreaterThan(0)
        ->and(OrderItem::query()->where('status', ItemStatusEnum::Canceled)->count())->toBeGreaterThan(0);

    House::approve($waiting);
    if ($session->refresh()->status === SessionStatusEnum::Open) {
        House::receive($session);
    }
    $closing = app(DayClosingService::class)->close(House::staff(StaffRoleEnum::Cashier));

    expect(Invariants::violations())->toBe([])
        ->and($session->refresh()->status)->toBe(SessionStatusEnum::Closed)
        ->and($closing->refresh()->total_cents)->toBe($session->total_cents);
});

test('ten cashiers refunding the same payment make one refund', function (): void {
    $session = sessionWithFourGuests();
    $payment = House::approve(House::pix($session->guests()->firstOrFail(), PaymentTarget::stub($session->guests()->firstOrFail()->id)));

    expect(Race::run(10, 'refund', ['payment' => $payment->id]))->toEqual(['refunded' => 1, 'refused' => 9])
        ->and($payment->refresh()->status)->toBe(PaymentStatusEnum::Refunded)
        ->and(Invariants::violations())->toBe([]);
});

test('a refund racing the last approval ends in one of the two orders, never in between', function (): void {
    $session = House::open();
    $guests = [];
    foreach (['Ana', 'Caio'] as $nickname) {
        $guests[] = House::guest($session, $nickname);
        House::order($guests[count($guests) - 1], ['Batata frita' => 1]);
    }
    $payment = House::approve(House::pix($guests[0], PaymentTarget::stub($guests[0]->id)));
    $last = House::pix($guests[1]);
    $results = Race::run(20, 'refund-or-approve', ['payment' => $payment->id, 'last' => $last->id]);
    $isRefunded = $payment->refresh()->status === PaymentStatusEnum::Refunded;

    expect($results['approved'])->toBe(10)
        ->and($results['refunded'] ?? 0)->toBe($isRefunded ? 1 : 0)
        ->and($last->refresh()->status)->toBe(PaymentStatusEnum::Approved)
        ->and($session->refresh()->status)->toBe($isRefunded ? SessionStatusEnum::Open : SessionStatusEnum::Closed)
        ->and(House::bill($session)->dueCents)->toBe($isRefunded ? 2400 : 0)
        ->and(Invariants::violations())->toBe([]);
});

test('ten cashiers closing the day together make one closing', function (): void {
    foreach (range(1, 3) as $table) {
        House::receiveAll($table);
    }

    expect(Race::run(10, 'close-day'))->toEqual(['closed' => 1, 'refused' => 9])
        ->and(DayClosing::query()->sole()->total_cents)->toBe(6600)
        ->and(Invariants::violations())->toBe([]);
});

/*
 * Trinta garçons abrem, lançam, recebem e fecham em três mesas enquanto dez caixas fecham o dia sem parar.
 */
test('closing the day while tables open, pay and close leaves every tab in one closing or waiting', function (): void {
    expect(Race::run(40, 'evening'))->toEqual(['served' => 30, 'tried' => 10])
        ->and(Invariants::violations())->toBe([])
        ->and(DayClosing::query()->count())->toBeGreaterThan(0);

    if (TableSession::query()->whereNull('day_closing_id')->exists()) {
        app(DayClosingService::class)->close(House::staff(StaffRoleEnum::Cashier));
    }
    expect(TableSession::query()->whereNull('day_closing_id')->count())->toBe(0)
        ->and((int) DayClosing::query()->sum('total_cents'))->toBe((int) Payment::query()->sum('amount_cents'))
        ->and(Invariants::violations())->toBe([]);
});

/*
 * Contraprova: sem a trava, a mesma disputa precisa cobrar mais que a conta. Se não cobrasse, os testes
 * acima não provariam nada.
 */
test('counterproof: read, decide and write charges the table more than once', function (): void {
    $session = sessionWithFourGuests();
    Race::run(40, 'naive-pay', ['session' => $session->id]);

    expect(approvedCents($session))->toBeGreaterThan(app(BillService::class)->summary($session)->totalCents);
});

test('counterproof: the same tab with read, decide and write breaks the rules', function (): void {
    $session = sessionWithFourGuests();
    Race::run(40, 'naive-night', ['session' => $session->id]);

    expect(Invariants::violations())->not->toBe([]);
});

/*
 * Conferir antes e marcar sem filtro: ou uma regra quebra, ou o CHECK do banco recusa a comanda aberta.
 */
test('counterproof: checking before marking breaks the closing', function (): void {
    foreach (range(1, 3) as $table) {
        House::receiveAll($table);
    }
    $results = Race::run(40, 'naive-evening');

    expect(($results['broken'] ?? 0) + count(Invariants::violations()))->toBeGreaterThan(0);
});
