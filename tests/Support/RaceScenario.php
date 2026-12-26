<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\BusinessRuleException;
use App\Domain\ItemStatusEnum;
use App\Domain\PaymentMethodEnum;
use App\Domain\PaymentStatusEnum;
use App\Domain\PaymentTarget;
use App\Domain\SessionStatusEnum;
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
use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * O que cada processo da corrida faz, sempre pelos serviços de verdade. Perder a disputa é resultado esperado e
 * vira "refused"; qualquer outro erro derruba o processo e aparece no resultado.
 */
final readonly class RaceScenario
{
    /**
     * @param  array<string, int>  $arguments
     */
    public function __construct(private array $arguments, private int $number)
    {
        mt_srand($number);
    }

    public function run(string $name): string
    {
        return match ($name) {
            'open' => $this->attempt('opened', fn () => app(TableSessionService::class)->open($this->arguments['table'], House::staff(StaffRoleEnum::Waiter))),
            'guess-pin' => $this->attempt('entered', fn () => app(TableSessionService::class)->join($this->session()->diningTable, 'no', "G{$this->number}")),
            'claim-item' => $this->attempt('claimed', fn () => app(BillService::class)->claimItem($this->guest(), $this->arguments['item'], null)),
            'pay' => $this->attempt('paid', fn () => $this->payAndRepeatNotices($this->guest(), PaymentTarget::table())),
            'pay-unit-and-share' => $this->payUnitAndShare(),
            'same-token' => $this->attempt('paid', fn () => app(PaymentService::class)->startTable($this->guest(0), 'same', $this->arguments['cents'])),
            'mixed' => $this->number % 2 === 0 ? $this->order().'+'.$this->run('pay') : $this->run('pay').'+'.$this->order(),
            'night' => $this->night($this->payThenConfirm(...)),
            'refund' => $this->refund(),
            'refund-or-approve' => $this->number % 2 === 0 ? $this->refund() : $this->attempt('approved', fn () => House::approve(Payment::query()->findOrFail($this->arguments['last']))),
            'close-day' => $this->attempt('closed', fn () => app(DayClosingService::class)->close(House::staff(StaffRoleEnum::Cashier))),
            'evening' => $this->number % 4 === 0 ? $this->closeDayManyTimes($this->run(...)) : $this->serveTables(),
            'naive-pay' => $this->naivePay(),
            'naive-night' => $this->night(fn (): string => $this->naivePay()),
            'naive-evening' => $this->number % 4 === 0 ? $this->closeDayManyTimes(fn (): string => $this->naiveCloseDay()) : $this->serveTablesLater(),
        };
    }

    private function attempt(string $result, Closure $action): string
    {
        try {
            $action();
        } catch (BusinessRuleException) {
            return 'refused';
        }

        return $result;
    }

    private function session(): TableSession
    {
        return TableSession::query()->findOrFail($this->arguments['session']);
    }

    private function guest(?int $position = null): Guest
    {
        return $this->session()->guests()->orderBy('id')->get()[$position ?? $this->number % 4];
    }

    private function order(): string
    {
        return $this->attempt('ordered', fn () => House::order($this->guest(), ['Suco de laranja' => 1]));
    }

    private function payAndRepeatNotices(Guest $guest, PaymentTarget $target): void
    {
        $payment = House::pix($guest, $target);
        app(FakeGateway::class)->approve((string) $payment->provider_charge_id);
        $this->repeatNotices($payment);
    }

    private function repeatNotices(Payment $payment): void
    {
        foreach (["repeated-{$payment->id}", "repeated-{$payment->id}", "again-{$payment->id}-{$this->number}"] as $eventId) {
            $notice = app(FakeGateway::class)->signedNotice((string) $payment->provider_charge_id, $eventId);
            $status = app(Kernel::class)->handle($notice)->getStatusCode();
            app()->instance('request', Request::create('/'));
            if ($status !== 204) {
                throw new RuntimeException("notice answered {$status}");
            }
        }
    }

    private function payUnitAndShare(): string
    {
        $unit = fn (): string => $this->attempt('unit', fn () => $this->payAndRepeatNotices($this->guest(), PaymentTarget::stub(null)));
        $share = fn (): string => $this->attempt('share', fn () => $this->payAndRepeatNotices($this->guest(), PaymentTarget::share($this->arguments['share'])));

        return $this->number % 2 === 0 ? $unit().'+'.$share() : $share().'+'.$unit();
    }

    private function refund(): string
    {
        return $this->attempt('refunded', fn () => app(PaymentService::class)->refund(
            Payment::query()->findOrFail($this->arguments['payment']), House::staff(StaffRoleEnum::Cashier), 'Engano',
        ));
    }

    /**
     * Tudo o que acontece numa comanda, em ordem diferente em cada processo.
     *
     * @param  Closure(): string  $payTable
     */
    private function night(Closure $payTable): string
    {
        $cashier = House::staff(StaffRoleEnum::Cashier);
        $steps = [
            fn (): string => $this->order(),
            fn (): string => $this->attempt('ordered', fn () => House::orderForTable($this->session(), ['Caipirinha' => 1, 'Suco de laranja' => 1])),
            fn (): string => $this->attempt('claimed', function (): void {
                $item = $this->pick(app(BillService::class)->freeItems($this->session())->get());
                app(BillService::class)->claimItem($this->guest(), $item->id, $item->guest_id);
            }),
            fn (): string => $this->attempt('split', fn () => app(BillService::class)->split($this->session()->id, mt_rand(2, 6))),
            fn (): string => $this->attempt('paid', fn () => $this->payAndRepeatNotices($this->guest(), PaymentTarget::stub($this->guest()->id))),
            fn (): string => $this->attempt('paid', fn () => $this->payAndRepeatNotices($this->guest(), $this->openShare())),
            fn (): string => $this->attempt('declined', fn () => app(FakeGateway::class)->decline((string) House::pix($this->guest(), $this->openShare())->provider_charge_id)),
            fn (): string => $this->attempt('canceled', fn () => app(OrderService::class)->cancelItem(
                $this->pick(OrderItem::query()->whereNull('payment_id')->where('status', '!=', ItemStatusEnum::Canceled)->get())->id, $cashier, 'Engano',
            )),
            fn (): string => $this->attempt('late', fn () => $this->approveAfterCancel()),
            fn (): string => $this->attempt('received', fn () => House::receive($this->session(), $this->openShare(), PaymentMethodEnum::Card)),
            fn (): string => $this->attempt('refunded', fn () => app(PaymentService::class)->refund(
                $this->pick(Payment::query()->where('status', PaymentStatusEnum::Approved)->get()), $cashier, 'Engano',
            )),
            fn (): string => $this->attempt('undone', fn () => app(BillService::class)->undoSplit($this->session()->id, $this->pick(BillSplit::query()->get())->id)),
            fn (): string => $this->attempt('closed', fn () => app(TableSessionService::class)->close($this->session()->id, $cashier)),
            $payTable,
        ];
        foreach (array_keys($steps) as $index) {
            $steps[($index + $this->number) % count($steps)]();
        }

        return 'done';
    }

    /**
     * Metade começa um Pix do próprio canhoto e desiste antes de tentar a mesa toda.
     */
    private function payThenConfirm(): string
    {
        return $this->attempt('paid', function (): void {
            if ($this->number % 2 === 0) {
                app(PaymentService::class)->cancel($this->pixOfNewOrder(), $this->guest());
            }
            $this->payAndRepeatNotices($this->guest(), PaymentTarget::table());
        });
    }

    private function approveAfterCancel(): void
    {
        $payment = $this->pixOfNewOrder();
        app(PaymentService::class)->cancel($payment, House::staff(StaffRoleEnum::Cashier));
        House::provider(FakeModeEnum::ApproveAfterCancel);
        app(FakeGateway::class)->approve((string) $payment->provider_charge_id);
        House::provider(null);
    }

    /**
     * Dez processos dividem o mesmo aparelho e mudam a conta um do outro: como uma pessoa, tenta de novo.
     */
    private function pixOfNewOrder(): Payment
    {
        foreach (range(1, 5) as $try) {
            $this->order();
            try {
                return House::pix($this->guest(), PaymentTarget::stub($this->guest()->id));
            } catch (BusinessRuleException) {
                continue;
            }
        }

        throw new BusinessRuleException('the bill kept changing');
    }

    private function openShare(): PaymentTarget
    {
        return PaymentTarget::share($this->pick(app(BillService::class)->openShares($this->session())->get())->id);
    }

    /**
     * @template TModel
     *
     * @param  iterable<int, TModel>  $models
     * @return TModel
     */
    private function pick(iterable $models): mixed
    {
        $models = [...$models];
        if ($models === []) {
            throw new BusinessRuleException('nothing to pick');
        }

        return $models[mt_rand(0, count($models) - 1)];
    }

    private function serveTables(): string
    {
        foreach (range(1, 4) as $round) {
            usleep(mt_rand(0, 200_000));
            $this->attempt('served', function (): void {
                $session = app(TableSessionService::class)->open(1 + $this->number % 3, House::staff(StaffRoleEnum::Waiter));
                House::orderForTable($session, ['Suco de laranja' => mt_rand(1, 3)]);
                House::receive($session, method: $this->pick([PaymentMethodEnum::Cash, PaymentMethodEnum::Card]));
            });
        }

        return 'served';
    }

    /**
     * O salão espera os caixas conferirem e abre as mesas durante a pausa deles: a contraprova não depende de sorte.
     */
    private function serveTablesLater(): string
    {
        usleep(300_000);

        return $this->serveTables();
    }

    /**
     * @param  Closure(string): string  $close
     */
    private function closeDayManyTimes(Closure $close): string
    {
        $results = [];
        foreach (range(1, 12) as $round) {
            $results[] = $close('close-day');
            usleep(mt_rand(0, 120_000));
        }

        return in_array('broken', $results, true) ? 'broken' : 'tried';
    }

    /**
     * Ler, decidir e gravar, sem trava e sem condição. A pausa é o tempo que a rede e o código teriam no meio.
     */
    private function naivePay(): string
    {
        $items = app(BillService::class)->freeItems($this->session())->get();
        if ($items->isEmpty()) {
            return 'refused';
        }
        usleep(200_000);
        $payment = Payment::query()->create([
            'table_session_id' => $this->session()->id, 'guest_id' => $this->guest()->id, 'method' => PaymentMethodEnum::Cash,
            'amount_cents' => (int) $items->sum('price_cents'), 'status' => PaymentStatusEnum::Approved,
            'client_token' => Str::random(40), 'request_hash' => '', 'reference' => Str::random(40),
        ]);
        try {
            OrderItem::query()->whereKey($items->modelKeys())->update(['payment_id' => $payment->id]);
        } catch (QueryException) {
            return 'broken';
        }

        return 'paid';
    }

    /**
     * A primeira versão da decisão 13: confere e soma antes, marca depois e não filtra a situação.
     */
    private function naiveCloseDay(): string
    {
        if (app(DayClosingService::class)->blockers() !== []) {
            return 'refused';
        }
        $sessions = TableSession::query()->where('status', SessionStatusEnum::Closed)->whereNull('day_closing_id')->get();
        if ($sessions->isEmpty()) {
            return 'refused';
        }
        usleep(500_000);

        try {
            DB::transaction(function () use ($sessions): void {
                $totalCents = (int) $sessions->sum('total_cents');
                $closing = DayClosing::query()->create([
                    'user_id' => House::staff(StaffRoleEnum::Cashier)->id, 'sessions_count' => $sessions->count(),
                    'total_cents' => $totalCents, 'cash_cents' => $totalCents,
                ]);
                TableSession::query()->whereNull('day_closing_id')->update(['day_closing_id' => $closing->id]);
            });
        } catch (QueryException) {
            return 'broken';
        }

        return 'closed';
    }
}
