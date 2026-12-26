<?php

declare(strict_types=1);

namespace App\Livewire\Guest;

use App\Domain\BillSummary;
use App\Domain\BusinessRuleException;
use App\Domain\Money;
use App\Domain\PaymentStatusEnum;
use App\Domain\PaymentTarget;
use App\Domain\SessionStatusEnum;
use App\Livewire\Concerns\GuardsActions;
use App\Livewire\Concerns\IdentifiesGuest;
use App\Models\BillShare;
use App\Models\Guest;
use App\Models\Payment;
use App\Services\Bill\BillService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\QrCodeService;
use App\Services\Queries\GuestQuery;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * O pé da comanda: a conta e os canhotos. Cada centavo da conta aparece em um canhoto só.
 */
#[On('bill-changed')]
final class Stubs extends Component
{
    use GuardsActions;
    use IdentifiesGuest;

    #[Locked]
    public string $clientToken = '';

    public bool $withRest = false;

    public string $parts = '2';

    public function mount(string $qrToken): void
    {
        $this->qrToken = $qrToken;
        $this->clientToken = Str::random(40);
        $this->parts = (string) max(2, min(20, (int) $this->currentGuest()?->tableSession->guests()->count()));
    }

    /**
     * O meu canhoto; com o resto da mesa junto, tudo o que falta.
     */
    public function payMine(int $seenCents, PaymentService $paymentService): void
    {
        $target = $this->withRest ? PaymentTarget::table() : PaymentTarget::stub($this->currentGuest()?->id);
        $this->pay($target, $seenCents, $paymentService);
    }

    public function payRest(int $seenCents, PaymentService $paymentService): void
    {
        $this->pay(PaymentTarget::table(), $seenCents, $paymentService);
    }

    /**
     * O canhoto da mesa: só os itens sem dono.
     */
    public function payOwnerless(int $seenCents, PaymentService $paymentService): void
    {
        $this->pay(PaymentTarget::stub(null), $seenCents, $paymentService);
    }

    public function payShare(int $shareId, int $seenCents, PaymentService $paymentService): void
    {
        $this->pay(PaymentTarget::share($shareId), $seenCents, $paymentService);
    }

    public function split(BillService $billService): void
    {
        $this->validate(['parts' => ['required', 'integer', 'between:2,20']]);

        $this->change(fn () => $billService->split($this->requireGuest()->table_session_id, (int) $this->parts));
    }

    public function undoSplit(int $splitId, BillService $billService): void
    {
        $this->change(fn () => $billService->undoSplit($this->requireGuest()->table_session_id, $splitId));
    }

    public function cancelPayment(PaymentService $paymentService): void
    {
        $this->change(function () use ($paymentService): void {
            $guest = $this->requireGuest();
            $payment = $paymentService->pendingFor($guest) ?? throw new BusinessRuleException('Este pagamento já terminou. Confira a conta.');
            $paymentService->cancel($payment, $guest);
        });
    }

    public function checkPayment(PaymentService $paymentService): void
    {
        $this->attempt(function () use ($paymentService): void {
            $payment = $paymentService->pendingFor($this->requireGuest());
            if (is_null($payment) || $paymentService->sync($payment)->status !== PaymentStatusEnum::Pending) {
                $this->dispatch('bill-changed');
                $this->dispatch('focus-on', target: 'foot');
            }
        });
    }

    private function pay(PaymentTarget $target, int $seenCents, PaymentService $paymentService): void
    {
        $this->change(function () use ($target, $seenCents, $paymentService): void {
            try {
                $paymentService->start($this->requireGuest(), $target, $this->clientToken, $seenCents);
            } catch (BusinessRuleException $exception) {
                $this->clientToken = Str::random(40);

                throw $exception;
            }
            $this->clientToken = Str::random(40);
            $this->withRest = false;
        });
    }

    /**
     * Depois de mexer na conta, a comanda se relê e o foco vai para o pé, porque o botão tocado some.
     *
     * @param  Closure(): mixed  $work
     */
    private function change(Closure $work): void
    {
        $this->attempt($work);
        $this->dispatch('bill-changed');
        $this->dispatch('focus-on', target: 'foot');
    }

    /**
     * O que ninguém pagou nem está pagando, por dono. O de quem olha vem primeiro.
     *
     * @param  array<int, string>  $nicknames
     * @return array<int, array<string, mixed>>
     */
    private function openStubs(Guest $guest, BillSummary $summary, array $nicknames): array
    {
        $stubs = [];
        foreach ($nicknames as $id => $nickname) {
            if ($id !== $guest->id && ($summary->stubs[$id] ?? 0) > 0) {
                $stubs[] = ['key' => "guest-{$id}", 'name' => $nickname, 'hint' => 'a pagar', 'amount' => Money::format($summary->stubs[$id]), 'state' => 'open'];
            }
        }

        return $stubs;
    }

    /**
     * @param  Collection<int, BillShare>  $shares
     * @param  array<int, string>  $nicknames
     * @return array<int, array<string, mixed>>
     */
    private function shareStubs(Collection $shares, ?Payment $myPending, array $nicknames): array
    {
        $stubs = [];
        foreach ($shares->groupBy('bill_split_id') as $sameSplit) {
            foreach ($sameSplit->values() as $index => $share) {
                if (! is_null($myPending) && $share->payment_id === $myPending->id) {
                    continue;
                }
                $stubs[] = [
                    'key' => "share-{$share->id}",
                    'name' => 'Parte '.($index + 1),
                    'hint' => is_null($share->payment) ? "de {$sameSplit->count()} iguais" : $nicknames[$share->payment->guest_id] ?? 'caixa',
                    'amount' => Money::format($share->amount_cents),
                    'cents' => $share->amount_cents,
                    'shareId' => $share->id,
                    'state' => $this->state($share->payment),
                ];
            }
        }

        return $stubs;
    }

    /**
     * O que cada pagamento cobre fora das divisões, que já têm os canhotos delas.
     *
     * @param  Collection<int, Payment>  $payments
     * @param  array<int, string>  $nicknames
     * @return array<int, array<string, mixed>>
     */
    private function paymentStubs(Collection $payments, ?Payment $myPending, array $nicknames): array
    {
        $stubs = [];
        foreach ($payments as $payment) {
            $itemCents = $payment->amount_cents - (int) $payment->shares->sum('amount_cents');
            if ($itemCents === 0 || $payment->id === $myPending?->id) {
                continue;
            }
            $stubs[] = [
                'key' => "payment-{$payment->id}",
                'name' => $nicknames[$payment->guest_id] ?? 'Caixa',
                'hint' => '',
                'amount' => Money::format($itemCents),
                'state' => $this->state($payment),
            ];
        }

        return $stubs;
    }

    private function state(?Payment $payment): string
    {
        return match ($payment?->status) {
            null => 'open',
            PaymentStatusEnum::Approved => 'paid',
            PaymentStatusEnum::Refunding => 'refunding',
            default => 'paying',
        };
    }

    /**
     * Como terminou o último Pix deste aparelho, quando não terminou em pago.
     *
     * @return ?array{label: string, reason: string}
     */
    private function outcome(?Payment $payment): ?array
    {
        return match ($payment?->status) {
            PaymentStatusEnum::Declined => ['label' => 'recusado', 'reason' => 'O banco recusou o Pix. Nada foi cobrado; dá para tentar de novo.'],
            PaymentStatusEnum::Expired => ['label' => 'vencido', 'reason' => 'O Pix venceu antes de ser pago. Nada foi cobrado.'],
            PaymentStatusEnum::Canceled => ['label' => 'cancelado', 'reason' => 'O Pix foi cancelado. Nada foi cobrado.'],
            PaymentStatusEnum::Refunded => ['label' => 'devolvido', 'reason' => 'O dinheiro deste Pix foi devolvido.'],
            PaymentStatusEnum::Refunding => ['label' => 'em estorno', 'reason' => 'O dinheiro deste Pix está sendo devolvido.'],
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function pix(Payment $payment, QrCodeService $qrCodeService): array
    {
        $seconds = max(0, (int) now()->diffInSeconds($payment->expires_at));

        return [
            'amount' => Money::format($payment->amount_cents),
            'code' => $payment->pix_code,
            'qr' => is_null($payment->pix_code) ? null : $qrCodeService->svg($payment->pix_code),
            'timeLeft' => sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60),
        ];
    }

    public function render(BillService $billService, PaymentService $paymentService, GuestQuery $guestQuery, QrCodeService $qrCodeService): View
    {
        $guest = $this->currentGuest();
        if (is_null($guest)) {
            return view('livewire.guest.stubs-gone');
        }

        $session = $guest->tableSession;
        $summary = $billService->summary($session);
        $isOpen = $session->status === SessionStatusEnum::Open;
        $myPending = $paymentService->pendingFor($guest);
        $payments = $guestQuery->livePayments($session);
        $shares = $billService->shares($session);
        /** @var array<int, string> $nicknames */
        $nicknames = $session->guests()->orderBy('id')->pluck('nickname', 'id')->all();
        $myCents = $summary->stubs[$guest->id] ?? 0;
        $outcome = is_null($myPending) ? $this->outcome($guestQuery->lastPayment($guest)) : null;
        $mustPayAll = $this->withRest || $myCents === 0;

        return view('livewire.guest.stubs', [
            'isOpen' => $isOpen,
            'hasBill' => $summary->totalCents > 0,
            'isTorn' => ! $isOpen || $payments->isNotEmpty() || $shares->isNotEmpty(),
            'total' => Money::format($summary->totalCents),
            'paid' => Money::format($summary->paidCents),
            'inProgress' => Money::format($summary->inProgressCents),
            'due' => Money::format($summary->dueCents),
            'dueCents' => $summary->dueCents,
            'canPay' => $isOpen && is_null($myPending),
            'canSplit' => $isOpen && $summary->dueCents > $summary->openSharesCents,
            'splits' => $shares->groupBy('bill_split_id')->map(fn (Collection $sameSplit): array => [
                'parts' => $sameSplit->count(),
                'canUndo' => $isOpen && $sameSplit->whereNotNull('payment_id')->isEmpty(),
            ])->all(),
            'pix' => is_null($myPending) ? null : $this->pix($myPending, $qrCodeService),
            'hasMine' => $isOpen && is_null($myPending) && ($summary->dueCents > 0 || ! is_null($outcome)),
            'myName' => $guest->nickname,
            'myAmount' => Money::format($myCents),
            'hasMyItems' => $myCents > 0,
            'hasRest' => $myCents > 0 && $summary->dueCents > $myCents,
            'payCents' => $mustPayAll ? $summary->dueCents : $myCents,
            'payAmount' => Money::format($mustPayAll ? $summary->dueCents : $myCents),
            'outcome' => $outcome,
            'openStubs' => $this->openStubs($guest, $summary, $nicknames),
            'ownerlessCents' => $summary->stubs[0] ?? 0,
            'ownerlessAmount' => Money::format($summary->stubs[0] ?? 0),
            'shareStubs' => $this->shareStubs($shares, $myPending, $nicknames),
            'paymentStubs' => $this->paymentStubs($payments, $myPending, $nicknames),
        ]);
    }
}
