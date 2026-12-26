<?php

declare(strict_types=1);

namespace App\Livewire\Station;

use App\Domain\ItemStatusEnum;
use App\Livewire\Concerns\GuardsActions;
use App\Livewire\Concerns\StandsAtStation;
use App\Models\OrderItem;
use App\Services\Kitchen\KitchenService;
use App\Services\Queries\FloorQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Board extends Component
{
    use GuardsActions;
    use StandsAtStation;

    #[Locked]
    public int $loweredOrderId = 0;

    /**
     * Desce a comanda do trilho; tocar de novo a devolve.
     */
    public function lower(int $orderId): void
    {
        $this->loweredOrderId = $this->loweredOrderId === $orderId ? 0 : $orderId;
    }

    public function start(int $orderId, KitchenService $kitchenService): void
    {
        $this->attempt(fn (): bool => $kitchenService->start($orderId, $this->stationId));
        $this->dispatch('focus-on', target: "finish-{$orderId}");
    }

    public function ready(int $orderId, KitchenService $kitchenService): void
    {
        if ($this->attempt(fn (): bool => $kitchenService->ready($orderId, $this->stationId))) {
            $this->loweredOrderId = 0;
            $this->dispatch('focus-on', target: 'rail');
        }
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
                    'note' => (string) $unit->note,
                ];
            }

            $minutes = (int) $order->created_at?->diffInMinutes(now());
            $canStart = $units->contains(fn (OrderItem $unit): bool => $unit->status === ItemStatusEnum::Received);
            $tickets[] = [
                'orderId' => (int) $orderId,
                'table' => $order->tableSession->diningTable->name,
                'nickname' => $order->guest->nickname ?? 'garçom',
                'minutes' => $minutes,
                'isLate' => $minutes >= (int) config('seatpay.late_after_minutes'),
                'isDown' => $this->loweredOrderId === (int) $orderId,
                'canStart' => $canStart,
                'canFinish' => $units->contains(fn (OrderItem $unit): bool => $unit->status === ItemStatusEnum::Preparing),
                'statusLabel' => ($canStart ? ItemStatusEnum::Received : ItemStatusEnum::Preparing)->label(),
                'lines' => $lines,
            ];
        }

        return $tickets;
    }

    public function render(KitchenService $kitchenService, FloorQuery $floorQuery): View
    {
        $tickets = $this->tickets($kitchenService);

        return view('livewire.station.board', [
            'tickets' => $tickets,
            'lateCount' => count(array_filter(array_column($tickets, 'isLate'))),
            'stations' => $this->stationLinks('station.board', $floorQuery),
            'soldOutCount' => $floorQuery->stationItems($this->stationId)->where('is_available', false)->count(),
            'soldOutUrl' => route('station.sold-out', ['estacao' => $this->stationSlug]),
        ]);
    }
}
