<?php

declare(strict_types=1);

use App\Domain\PaymentStatusEnum;
use App\Domain\SessionStatusEnum;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\TableSession;
use App\Services\Bill\BillService;
use Tests\Support\House;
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
        ->and(Payment::query()->where('status', PaymentStatusEnum::Approved)->count())->toBeGreaterThan(0)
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
