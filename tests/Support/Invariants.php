<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\ItemStatusEnum;
use App\Domain\PaymentMethodEnum;
use App\Domain\PaymentStatusEnum;
use App\Domain\SessionStatusEnum;
use App\Models\BillShare;
use App\Models\BillSplit;
use App\Models\DayClosing;
use App\Models\FakeCharge;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\TableSession;

/**
 * O que tem de ser verdade sobre o dinheiro em qualquer momento, lido direto das tabelas.
 */
final class Invariants
{
    /**
     * @return array<int, string> uma frase por regra quebrada; vazio é o certo
     */
    public static function violations(): array
    {
        return [...self::payments(), ...self::splits(), ...self::sessions(), ...self::closings()];
    }

    /**
     * @return array<int, string>
     */
    private static function payments(): array
    {
        $violations = [];
        foreach (Payment::query()->get() as $payment) {
            $holds = $payment->status->isLive() && is_null($payment->late_approved_at);
            $coveredCents = (int) $payment->items()->sum('price_cents') + (int) $payment->shares()->sum('amount_cents');
            if ($coveredCents !== ($holds ? $payment->amount_cents : 0)) {
                $violations[] = "payment {$payment->id} ({$payment->status->value}) of {$payment->amount_cents} covers {$coveredCents}";
            }
            if ($payment->items()->where('status', ItemStatusEnum::Canceled)->exists()) {
                $violations[] = "payment {$payment->id} covers a canceled unit";
            }

            if ($payment->method !== PaymentMethodEnum::Pix) {
                continue;
            }
            $charge = FakeCharge::query()->where('reference', $payment->reference)->first()?->status;
            $isMoneyInPlace = match ($payment->status) {
                PaymentStatusEnum::Approved => $charge === PaymentStatusEnum::Approved,
                PaymentStatusEnum::Refunded => $charge === PaymentStatusEnum::Refunded,
                PaymentStatusEnum::Refunding => in_array($charge, [PaymentStatusEnum::Approved, PaymentStatusEnum::Refunded], true),
                default => $charge !== PaymentStatusEnum::Refunded,
            };
            if (! $isMoneyInPlace) {
                $violations[] = "payment {$payment->id} is {$payment->status->value} and the provider says {$charge?->value}";
            }
        }

        return $violations;
    }

    /**
     * @return array<int, string>
     */
    private static function splits(): array
    {
        $violations = [];
        foreach (BillSplit::query()->get() as $split) {
            $shareCents = (int) $split->shares()->sum('amount_cents');
            $itemCents = (int) $split->items()->sum('price_cents');
            if ($shareCents !== $itemCents || $shareCents === 0) {
                $violations[] = "split {$split->id}: shares add up to {$shareCents}, units to {$itemCents}";
            }
        }
        if (OrderItem::query()->whereNotNull('bill_split_id')->where('status', ItemStatusEnum::Canceled)->exists()) {
            $violations[] = 'a canceled unit is still in a split';
        }

        return $violations;
    }

    /**
     * @return array<int, string>
     */
    private static function sessions(): array
    {
        $violations = [];
        foreach (TableSession::query()->get() as $session) {
            $totalCents = (int) $session->items()->where('status', '!=', ItemStatusEnum::Canceled)->sum('price_cents');
            $paidCents = (int) Payment::query()->where('table_session_id', $session->id)->where('status', PaymentStatusEnum::Approved)->sum('amount_cents');
            $bill = House::bill($session);
            if ($bill->totalCents !== $totalCents || $bill->paidCents !== $paidCents || $paidCents > $totalCents) {
                $violations[] = "session {$session->id}: total {$totalCents}, paid {$paidCents}, bill says {$bill->totalCents} and {$bill->paidCents}";
            }
            if ($bill->dueCents !== $bill->openSharesCents + (int) array_sum($bill->stubs)) {
                $violations[] = "session {$session->id}: stubs do not add up to what is due";
            }

            $isOpen = $session->status === SessionStatusEnum::Open;
            if ($isOpen && $bill->isSettled()) {
                $violations[] = "session {$session->id} is settled and still open";
            }
            if (! $isOpen && ($paidCents !== $totalCents || $session->total_cents !== $totalCents || $session->paid_cents !== $paidCents)) {
                $violations[] = "session {$session->id} closed with total {$totalCents} ({$session->total_cents}) and paid {$paidCents} ({$session->paid_cents})";
            }
        }
        if (BillShare::query()->where('amount_cents', '<=', 0)->exists()) {
            $violations[] = 'a share is worth nothing';
        }

        return $violations;
    }

    /**
     * @return array<int, string>
     */
    private static function closings(): array
    {
        $violations = [];
        foreach (DayClosing::query()->get() as $closing) {
            $sessions = $closing->tableSessions()->get();
            $approvedCents = (int) Payment::query()->whereIn('table_session_id', $sessions->modelKeys())->where('status', PaymentStatusEnum::Approved)->sum('amount_cents');
            $sessionCents = (int) $sessions->sum('total_cents');
            if ($sessions->isEmpty() || $closing->sessions_count !== $sessions->count()) {
                $violations[] = "closing {$closing->id} says {$closing->sessions_count} sessions and has {$sessions->count()}";
            }
            if ($closing->total_cents !== $sessionCents || $closing->pix_cents + $closing->cash_cents + $closing->card_cents !== $approvedCents || $approvedCents !== $sessionCents) {
                $violations[] = "closing {$closing->id}: total {$closing->total_cents}, sessions {$sessionCents}, payments {$approvedCents}";
            }
        }
        if (TableSession::query()->where('status', SessionStatusEnum::Open)->whereNotNull('day_closing_id')->exists()) {
            $violations[] = 'an open session is inside a closing';
        }

        $closedCents = (int) TableSession::query()->where('status', SessionStatusEnum::Closed)->sum('total_cents');
        $waitingCents = (int) TableSession::query()->where('status', SessionStatusEnum::Closed)->whereNull('day_closing_id')->sum('total_cents');
        $reportedCents = (int) DayClosing::query()->sum('total_cents');
        if ($reportedCents + $waitingCents !== $closedCents) {
            $violations[] = "closings add up to {$reportedCents}, waiting {$waitingCents}, closed sessions {$closedCents}";
        }

        return $violations;
    }
}
