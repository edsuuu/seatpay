<?php

declare(strict_types=1);

namespace App\Livewire\Station;

use App\Domain\ItemStatusEnum;
use App\Livewire\Concerns\GuardsActions;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\Kitchen\KitchenService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Board extends Component
{
    use GuardsActions;

    #[Locked]
    public int $stationId = 0;

    #[Locked]
    public string $stationName = '';

    /**
     * Quem trabalha numa estação só vê a dela; o gerente escolhe pelo endereço (?estacao=bar).
     */
    public function mount(KitchenService $kitchenService): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        $station = $kitchenService->stationFor($user, request()->string('estacao')->toString());
        $this->stationId = $station->id;
        $this->stationName = $station->name;
    }

    public function start(int $orderId, KitchenService $kitchenService): void
    {
        $this->attempt(fn (): bool => $kitchenService->start($orderId, $this->stationId));
    }

    public function ready(int $orderId, KitchenService $kitchenService): void
    {
        $this->attempt(fn (): bool => $kitchenService->ready($orderId, $this->stationId));
    }

    /**
     * Uma comanda por pedido, da mais antiga para a mais nova.
     *
     * @return array<int, array<string, mixed>>
     */
    private function tickets(KitchenService $kitchenService): array
    {
        $tickets = [];
        foreach ($kitchenService->queue($this->stationId)->groupBy('order_id') as $orderId => $units) {
            $order = $units->firstOrFail()->order;
            $lines = [];
            foreach ($units->groupBy('line') as $line => $sameLine) {
                $unit = $sameLine->firstOrFail();
                $lines[] = [
                    'key' => "{$orderId}-{$line}",
                    'quantity' => $sameLine->count(),
                    'name' => $unit->name,
                    'options' => implode(', ', $unit->options),
                    'note' => $unit->note,
                    'statusLabel' => $unit->status->label(),
                ];
            }

            $minutes = (int) $order->created_at?->diffInMinutes(now());
            $tickets[] = [
                'orderId' => (int) $orderId,
                'table' => $order->tableSession->diningTable->name,
                'nickname' => $order->guest->nickname ?? 'garçom',
                'minutes' => $minutes,
                'isLate' => $minutes >= (int) config('seatpay.late_after_minutes'),
                'canStart' => $units->contains(fn (OrderItem $unit): bool => $unit->status === ItemStatusEnum::Received),
                'canFinish' => $units->contains(fn (OrderItem $unit): bool => $unit->status === ItemStatusEnum::Preparing),
                'lines' => $lines,
            ];
        }

        return $tickets;
    }

    public function render(KitchenService $kitchenService): View
    {
        return view('livewire.station.board', [
            'tickets' => $this->tickets($kitchenService),
        ]);
    }
}
