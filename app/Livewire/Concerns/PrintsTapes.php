<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Domain\Money;
use App\Models\DayClosing;

trait PrintsTapes
{
    /**
     * O fechamento pronto para a fita.
     *
     * @return array<string, mixed>
     */
    private function tape(DayClosing $closing): array
    {
        return [
            'id' => $closing->id,
            'closedAt' => (string) $closing->created_at?->timezone((string) config('seatpay.timezone'))->format('d/m/Y, H:i'),
            'closedBy' => $closing->user->name,
            'methods' => [
                'Pix' => Money::format($closing->pix_cents),
                'Dinheiro' => Money::format($closing->cash_cents),
                'Maquininha' => Money::format($closing->card_cents),
            ],
            'total' => Money::format($closing->total_cents),
            'refunded' => Money::format($closing->refunded_cents),
            'counts' => [
                'Comandas' => $closing->sessions_count,
                'Itens vendidos' => $closing->sold_items_count,
                'Itens cancelados' => $closing->canceled_items_count,
            ],
            'exportUrl' => route('cashier.closing.export', $closing->id),
        ];
    }
}
