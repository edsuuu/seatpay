<?php

declare(strict_types=1);

namespace App\Livewire\Cashier;

use App\Domain\Money;
use App\Services\Bill\BillService;
use App\Services\Queries\CashierQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * A única tabela do produto: uma linha por comanda aberta.
 */
#[On('bill-changed')]
final class Sessions extends Component
{
    #[Locked]
    public int $currentId = 0;

    public function mount(?string $currentId = null): void
    {
        $this->currentId = (int) $currentId;
    }

    public function render(CashierQuery $cashierQuery, BillService $billService): View
    {
        $sessions = $cashierQuery->openSessions();
        $summaries = $billService->summaries($sessions->pluck('id')->all());

        $rows = [];
        foreach ($sessions as $session) {
            $summary = $summaries[$session->id];
            $rows[] = [
                'id' => $session->id,
                'url' => route('cashier.sessions.show', $session->id),
                'table' => $session->diningTable->name,
                'people' => $session->guests->pluck('nickname')->implode(', '),
                'total' => Money::format($summary->totalCents),
                'paid' => Money::format($summary->paidCents),
                'inProgress' => Money::format($summary->inProgressCents),
                'isPaying' => $summary->inProgressCents > 0,
                'due' => Money::format($summary->dueCents),
                'isCurrent' => $session->id === $this->currentId,
            ];
        }

        return view('livewire.cashier.sessions', [
            'rows' => $rows,
            'due' => Money::format((int) array_sum(array_column($summaries, 'dueCents'))),
        ]);
    }
}
