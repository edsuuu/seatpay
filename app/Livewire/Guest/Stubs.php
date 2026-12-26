<?php

declare(strict_types=1);

namespace App\Livewire\Guest;

use App\Domain\BusinessRuleException;
use App\Domain\Money;
use App\Domain\PaymentStatusEnum;
use App\Livewire\Concerns\GuardsActions;
use App\Livewire\Concerns\IdentifiesGuest;
use App\Services\Bill\BillService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\QrCodeService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

#[On('bill-changed')]
final class Stubs extends Component
{
    use GuardsActions;
    use IdentifiesGuest;

    #[Locked]
    public string $clientToken = '';

    public function mount(string $qrToken): void
    {
        $this->qrToken = $qrToken;
        $this->clientToken = Str::random(40);
    }

    public function payTable(int $seenCents, PaymentService $paymentService): void
    {
        $started = $this->attempt(function () use ($seenCents, $paymentService): void {
            try {
                $paymentService->startTable($this->requireGuest(), $this->clientToken, $seenCents);
            } catch (BusinessRuleException $exception) {
                $this->clientToken = Str::random(40);

                throw $exception;
            }
        });

        if ($started) {
            $this->clientToken = Str::random(40);
        }
    }

    public function checkPayment(PaymentService $paymentService): void
    {
        $this->attempt(function () use ($paymentService): void {
            $payment = $paymentService->pendingFor($this->requireGuest());
            if (is_null($payment) || $paymentService->sync($payment)->status !== PaymentStatusEnum::Pending) {
                $this->dispatch('bill-changed');
            }
        });
    }

    public function render(BillService $billService, PaymentService $paymentService, QrCodeService $qrCodeService): View
    {
        $guest = $this->currentGuest();
        $summary = is_null($guest) ? null : $billService->summary($guest->tableSession);
        $payment = is_null($guest) ? null : $paymentService->pendingFor($guest);

        return view('livewire.guest.stubs', [
            'hasBill' => ! is_null($summary) && $summary->totalCents > 0,
            'total' => Money::format((int) $summary?->totalCents),
            'paid' => Money::format((int) $summary?->paidCents),
            'inProgress' => Money::format((int) $summary?->inProgressCents),
            'due' => Money::format((int) $summary?->dueCents),
            'dueCents' => (int) $summary?->dueCents,
            'isPaying' => ! is_null($payment),
            'someoneIsPaying' => is_null($payment) && (int) $summary?->inProgressCents > 0,
            'paymentAmount' => Money::format((int) $payment?->amount_cents),
            'pixCode' => $payment?->pix_code,
            'pixQr' => is_null($payment?->pix_code) ? null : $qrCodeService->svg($payment->pix_code),
        ]);
    }
}
