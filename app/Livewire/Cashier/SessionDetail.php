<?php

declare(strict_types=1);

namespace App\Livewire\Cashier;

use App\Domain\BillSummary;
use App\Domain\BusinessRuleException;
use App\Domain\Money;
use App\Domain\PaymentMethodEnum;
use App\Domain\PaymentStatusEnum;
use App\Domain\PaymentTarget;
use App\Domain\SessionStatusEnum;
use App\Livewire\Concerns\CancelsItems;
use App\Livewire\Concerns\GuardsActions;
use App\Livewire\Concerns\IdentifiesStaff;
use App\Models\BillShare;
use App\Models\Payment;
use App\Models\TableSession;
use App\Services\Bill\BillService;
use App\Services\Payments\PaymentService;
use App\Services\Queries\CashierQuery;
use App\Services\Tables\TableSessionService;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A comanda vista pelo caixa. O valor que o botão leva só serve para avisar que a conta mudou.
 */
final class SessionDetail extends Component
{
    use CancelsItems;
    use GuardsActions;
    use IdentifiesStaff;

    #[Locked]
    public int $sessionId = 0;

    #[Locked]
    public string $clientToken = '';

    public function mount(string $sessionId): void
    {
        $this->sessionId = TableSession::query()->findOrFail((int) $sessionId)->id;
        $this->clientToken = Str::random(40);
    }

    public function receiveTable(string $method, int $seenCents, PaymentService $paymentService): void
    {
        $this->receive(PaymentTarget::table(), $method, $seenCents, $paymentService);
    }

    /**
     * O canhoto de uma pessoa; zero é o da mesa, dos itens sem dono.
     */
    public function receiveStub(int $guestId, string $method, int $seenCents, PaymentService $paymentService): void
    {
        $this->receive(PaymentTarget::stub($guestId === 0 ? null : $guestId), $method, $seenCents, $paymentService);
    }

    public function receiveShare(int $shareId, string $method, int $seenCents, PaymentService $paymentService): void
    {
        $this->receive(PaymentTarget::share($shareId), $method, $seenCents, $paymentService);
    }

    public function refund(int $paymentId, PaymentService $paymentService): void
    {
        $reason = $this->reasons["payment-{$paymentId}"] ?? '';
        $this->change(function () use ($paymentId, $reason, $paymentService): void {
            $paymentService->refund($this->payment($paymentId), $this->staff(), is_string($reason) ? $reason : '');
            unset($this->reasons["payment-{$paymentId}"]);
        }, 'payments');
    }

    public function cancelPayment(int $paymentId, PaymentService $paymentService): void
    {
        $this->change(fn (): Payment => $paymentService->cancel($this->payment($paymentId), $this->staff()), 'payments');
    }

    /**
     * Relê no provedor o Pix pendente ou o estorno em curso, sem esperar a conciliação.
     */
    public function checkPayment(int $paymentId, PaymentService $paymentService): void
    {
        $this->change(function () use ($paymentId, $paymentService): void {
            $before = $this->payment($paymentId);
            $status = $before->status;
            if ($paymentService->sync($before)->status === $status) {
                throw new BusinessRuleException("Conferido agora: continua {$status->label()}.");
            }
        }, 'payments');
    }

    public function close(TableSessionService $tableSessionService): void
    {
        $this->change(fn () => $tableSessionService->close($this->sessionId, $this->staff()), 'foot');
    }

    /**
     * Recusa por regra não criou nada, então o próximo toque leva token novo. Em falha de verdade o token fica, e o
     * reenvio devolve o mesmo pagamento.
     */
    private function receive(PaymentTarget $target, string $method, int $seenCents, PaymentService $paymentService): void
    {
        $this->change(function () use ($target, $method, $seenCents, $paymentService): void {
            try {
                $paymentService->receive(
                    $this->sessionId,
                    $this->staff(),
                    $target,
                    PaymentMethodEnum::tryFrom($method) ?? throw new BusinessRuleException('No caixa, receba em dinheiro ou na maquininha.'),
                    $this->clientToken,
                    $seenCents,
                );
            } catch (BusinessRuleException $exception) {
                $this->clientToken = Str::random(40);

                throw $exception;
            }
            $this->clientToken = Str::random(40);
        }, 'foot');
    }

    /**
     * @param  Closure(): mixed  $work
     */
    private function change(Closure $work, string $focus): void
    {
        $this->attempt($work);
        $this->dispatch('bill-changed');
        $this->dispatch('focus-on', target: $focus);
    }

    /**
     * Só pagamento desta comanda: o identificador vem do navegador.
     */
    private function payment(int $paymentId): Payment
    {
        return Payment::query()->where('table_session_id', $this->sessionId)->find($paymentId)
            ?? throw new BusinessRuleException('Este pagamento não é desta comanda.');
    }

    /**
     * O que se recebe agora: a mesa toda, cada canhoto e cada parte em aberto.
     *
     * @param  Collection<int, BillShare>  $shares
     * @param  array<int, string>  $nicknames
     * @return array<int, array<string, mixed>>
     */
    private function toReceive(BillSummary $summary, Collection $shares, array $nicknames): array
    {
        $stubs = [];
        foreach ([0 => 'Mesa'] + $nicknames as $guestId => $name) {
            $cents = $summary->stubs[$guestId] ?? 0;
            if ($cents > 0) {
                $stubs[] = ['key' => "stub-{$guestId}", 'name' => $name, 'hint' => $guestId === 0 ? 'itens sem dono' : 'o canhoto', 'action' => 'receiveStub', 'id' => $guestId, 'cents' => $cents, 'amount' => Money::format($cents)];
            }
        }
        foreach ($shares->groupBy('bill_split_id') as $sameSplit) {
            foreach ($sameSplit->values() as $index => $share) {
                if (is_null($share->payment_id)) {
                    $stubs[] = ['key' => "share-{$share->id}", 'name' => 'Parte '.($index + 1), 'hint' => "de {$sameSplit->count()} iguais", 'action' => 'receiveShare', 'id' => $share->id, 'cents' => $share->amount_cents, 'amount' => Money::format($share->amount_cents)];
                }
            }
        }

        return $stubs;
    }

    /**
     * @param  Collection<int, Payment>  $payments
     * @return array<int, array<string, mixed>>
     */
    private function paymentRows(Collection $payments, bool $isOpen): array
    {
        $rows = [];
        foreach ($payments as $payment) {
            $isPending = $payment->status === PaymentStatusEnum::Pending;
            $rows[] = [
                'id' => $payment->id,
                'who' => is_null($payment->guest) ? 'Caixa' : $payment->guest->nickname,
                'method' => $payment->method->label(),
                'amount' => Money::format($payment->amount_cents),
                'at' => (string) $payment->created_at?->timezone((string) config('seatpay.timezone'))->format('H:i'),
                'status' => $payment->status->value,
                'statusLabel' => $payment->status->label(),
                'reason' => (string) $payment->refund_reason,
                'canCancel' => $isPending,
                'canCheck' => $isPending || $payment->status === PaymentStatusEnum::Refunding,
                'canRefund' => $isOpen && $payment->status === PaymentStatusEnum::Approved,
            ];
        }

        return $rows;
    }

    public function render(BillService $billService, CashierQuery $cashierQuery): View
    {
        $session = TableSession::query()->with('diningTable')->findOrFail($this->sessionId);
        $isOpen = $session->status === SessionStatusEnum::Open;
        $summary = $billService->summary($session);
        /** @var array<int, string> $nicknames */
        $nicknames = $session->guests()->orderBy('id')->pluck('nickname', 'id')->all();

        return view('livewire.cashier.session-detail', [
            'tableName' => $session->diningTable->name,
            'isOpen' => $isOpen,
            'isPaid' => ! $isOpen && $summary->paidCents > 0,
            'people' => implode(', ', $nicknames),
            'rows' => $this->itemRows($session, $isOpen, $billService),
            'total' => Money::format($summary->totalCents),
            'paid' => Money::format($summary->paidCents),
            'inProgress' => Money::format($summary->inProgressCents),
            'due' => Money::format($summary->dueCents),
            'dueCents' => $isOpen ? $summary->dueCents : 0,
            'stubs' => $isOpen ? $this->toReceive($summary, $billService->shares($session), $nicknames) : [],
            'payments' => $this->paymentRows($cashierQuery->payments($session), $isOpen),
            'canClose' => $isOpen && $summary->dueCents === 0 && $summary->inProgressCents === 0,
        ]);
    }
}
