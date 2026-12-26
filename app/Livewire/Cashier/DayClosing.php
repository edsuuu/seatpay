<?php

declare(strict_types=1);

namespace App\Livewire\Cashier;

use App\Livewire\Concerns\GuardsActions;
use App\Livewire\Concerns\IdentifiesStaff;
use App\Livewire\Concerns\PrintsTapes;
use App\Services\Closing\DayClosingService;
use App\Services\Payments\PaymentService;
use App\Services\Queries\CashierQuery;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class DayClosing extends Component
{
    use GuardsActions;
    use IdentifiesStaff;
    use PrintsTapes;

    public function close(DayClosingService $dayClosingService): void
    {
        $isClosed = $this->attempt(fn () => $dayClosingService->close($this->staff()));
        $this->dispatch('focus-on', target: $isClosed ? 'tape' : 'closing');
    }

    /**
     * Relê no provedor todos os Pix pendentes e estornos em curso, inclusive os de comanda já fechada.
     */
    public function reconcile(PaymentService $paymentService): void
    {
        $this->attempt(fn (): int => $paymentService->reconcile());
        $this->dispatch('focus-on', target: 'closing');
    }

    public function render(DayClosingService $dayClosingService, CashierQuery $cashierQuery): View
    {
        $blockers = $dayClosingService->blockers();
        $waiting = $cashierQuery->waitingClosing();
        $last = $cashierQuery->closings(1)->first();

        return view('livewire.cashier.day-closing', [
            'blockers' => $blockers,
            'waiting' => $waiting,
            'canClose' => $blockers === [] && $waiting > 0,
            'tape' => is_null($last) ? null : $this->tape($last),
        ]);
    }
}
