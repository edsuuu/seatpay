<?php

declare(strict_types=1);

use App\Domain\BusinessRuleException;
use App\Domain\ItemStatusEnum;
use App\Domain\PaymentMethodEnum;
use App\Domain\PaymentStatusEnum;
use App\Domain\PaymentTarget;
use App\Domain\StaffRoleEnum;
use App\Gateways\Payments\FakeGateway;
use App\Gateways\Payments\FakeModeEnum;
use App\Models\BillSplit;
use App\Models\DayClosing;
use App\Models\Guest;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\TableSession;
use App\Services\Bill\BillService;
use App\Services\Closing\DayClosingService;
use App\Services\Orders\OrderService;
use App\Services\Payments\PaymentService;
use App\Services\Tables\TableSessionService;
use Tests\Support\House;
use Tests\Support\Invariants;

/*
 * Várias noites sorteadas com semente fixa, só pelos serviços: as contas batem depois de cada passo, inclusive com o
 * provedor falhando no meio. Tudo o que a sorte escolhe sai de mt_rand, então a noite é sempre a mesma.
 */
test('after every step of a random load, no rule about money is broken', function (): void {
    House::build();
    mt_srand(20261225);
    $cashier = House::staff(StaffRoleEnum::Cashier);
    $bills = app(BillService::class);
    $payments = app(PaymentService::class);

    $pick = function (iterable $models): mixed {
        $models = [...$models];

        return $models === [] ? throw new BusinessRuleException('nothing to pick') : $models[mt_rand(0, count($models) - 1)];
    };
    $session = fn (): TableSession => $pick(TableSession::query()->where('status', 'open')->orderBy('id')->get());
    $guest = fn (TableSession $session): Guest => $pick($session->guests()->orderBy('id')->get());
    $paymentIn = fn (PaymentStatusEnum ...$statuses): Payment => $pick(Payment::query()->whereIn('status', $statuses)->orderBy('id')->get());
    $target = fn (TableSession $session): PaymentTarget => match (mt_rand(0, 3)) {
        0 => PaymentTarget::table(),
        1 => PaymentTarget::share($pick($bills->openShares($session)->orderBy('id')->get())->id),
        2 => PaymentTarget::stub(null),
        3 => PaymentTarget::stub($guest($session)->id),
    };

    $steps = [
        'open' => function (): void {
            $session = House::open(mt_rand(1, 3));
            foreach (['Ana', 'Caio', 'Bia'] as $nickname) {
                House::guest($session, $nickname);
            }
        },
        'order' => fn () => House::order($guest($session()), [$pick(['Batata frita', 'Caipirinha', 'Suco de laranja']) => mt_rand(1, 3)]),
        'orderForTable' => fn () => House::orderForTable($session(), ['Bolinho de feijoada' => 1]),
        'claimItem' => function () use ($bills, $session, $guest, $pick): void {
            $session = $session();
            $item = $pick($bills->freeItems($session)->orderBy('id')->get());
            $bills->claimItem($guest($session), $item->id, $item->guest_id);
        },
        'split' => fn () => $bills->split($session()->id, mt_rand(2, 20)),
        'undoSplit' => function () use ($bills, $pick): void {
            $split = $pick(BillSplit::query()->orderBy('id')->get());
            $bills->undoSplit($split->table_session_id, $split->id);
        },
        'pix' => function () use ($session, $guest, $target): void {
            $session = $session();
            House::pix($guest($session), $target($session));
        },
        'approve' => fn () => House::approve($paymentIn(PaymentStatusEnum::Pending)),
        'decline' => fn () => app(FakeGateway::class)->decline((string) $paymentIn(PaymentStatusEnum::Pending)->provider_charge_id),
        'cancel' => fn () => $payments->cancel($paymentIn(PaymentStatusEnum::Pending), $cashier),
        'receive' => function () use ($session, $target, $pick): void {
            $session = $session();
            House::receive($session, $target($session), $pick([PaymentMethodEnum::Cash, PaymentMethodEnum::Card]));
        },
        'refund' => fn () => $payments->refund($paymentIn(PaymentStatusEnum::Approved), $cashier, 'Engano'),
        'cancelItem' => fn () => app(OrderService::class)->cancelItem(
            $pick(OrderItem::query()->where('status', '!=', ItemStatusEnum::Canceled)->whereNull('payment_id')->orderBy('id')->get())->id, $cashier, 'Engano',
        ),
        'lateApproval' => function () use ($paymentIn): void {
            $payment = $paymentIn(PaymentStatusEnum::Canceled);
            House::provider(FakeModeEnum::ApproveAfterCancel);
            House::approve($payment);
        },
        'expire' => function () use ($payments): void {
            test()->travel(11)->minutes();
            $payments->reconcile();
        },
        'providerDown' => function () use ($payments, $paymentIn, $cashier): void {
            House::provider(FakeModeEnum::RefundDown);
            $payments->refund($paymentIn(PaymentStatusEnum::Approved), $cashier, 'Engano');
        },
        'reconcile' => fn () => $payments->reconcile(),
        'close' => fn () => app(TableSessionService::class)->close($session()->id, $cashier),
        'closeDay' => fn () => app(DayClosingService::class)->close($cashier),
    ];

    $happened = array_fill_keys(array_keys($steps), 0);
    foreach (range(1, 900) as $number) {
        $name = $pick(array_keys($steps));
        try {
            $steps[$name]();
            $happened[$name]++;
        } catch (BusinessRuleException) {
            // Recusa também é um passo: nada pode ter mudado de lugar.
        }
        House::provider(null);

        expect(Invariants::violations())->toBe([], "step {$number}, {$name}");
    }

    expect(array_keys($happened, 0, true))->toBe([])
        ->and(Payment::query()->whereNotNull('late_approved_at')->count())->toBeGreaterThan(0)
        ->and(DayClosing::query()->count())->toBeGreaterThan(1);
});
