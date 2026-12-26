<?php

declare(strict_types=1);

namespace App\Services\Queries;

use App\Domain\PaymentStatusEnum;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\TableSession;
use Illuminate\Database\Eloquent\Collection;

/**
 * Só leitura, para a tela do cliente. Regra de dinheiro mora nos serviços.
 */
final readonly class GuestQuery
{
    /**
     * Os pagamentos que seguram alguma coisa da conta. A aprovação tardia em devolução não segura nada.
     *
     * @return Collection<int, Payment>
     */
    public function livePayments(TableSession $session): Collection
    {
        return Payment::query()
            ->with('shares')
            ->where('table_session_id', $session->id)
            ->whereIn('status', array_filter(PaymentStatusEnum::cases(), fn (PaymentStatusEnum $status): bool => $status->isLive()))
            ->whereNull('late_approved_at')
            ->orderBy('id')
            ->get();
    }

    public function lastPayment(Guest $guest): ?Payment
    {
        return Payment::query()->where('guest_id', $guest->id)->latest('id')->first();
    }
}
