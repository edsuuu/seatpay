<?php

declare(strict_types=1);

namespace App\Livewire\Floor;

use App\Domain\Money;
use App\Livewire\Concerns\GuardsActions;
use App\Models\OrderItem;
use App\Services\Bill\BillService;
use App\Services\Kitchen\KitchenService;
use App\Services\Tables\TableSessionService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Component;

final class Tables extends Component
{
    use GuardsActions;

    public function deliver(int $orderId, int $line, KitchenService $kitchenService): void
    {
        $this->attempt(fn (): bool => $kitchenService->deliver($orderId, $line));
        $this->dispatch('focus-on', target: 'to-deliver');
    }

    /**
     * @param  Collection<int, OrderItem>  $readyUnits
     * @return array<int, array<string, mixed>>
     */
    private function tables(Collection $readyUnits, TableSessionService $tableSessionService, BillService $billService): array
    {
        $diningTables = $tableSessionService->tables();
        $summaries = $billService->summaries($diningTables->pluck('openSession.id')->filter()->values()->all());

        $tables = [];
        foreach ($diningTables as $diningTable) {
            $session = $diningTable->openSession;
            $summary = is_null($session) ? null : $summaries[$session->id];
            $tables[] = [
                'id' => $diningTable->id,
                'name' => $diningTable->name,
                'url' => route('floor.tables.show', $diningTable->id),
                'isOpen' => ! is_null($session),
                'people' => (string) $session?->guests->whereNull('revoked_at')->pluck('nickname')->implode(', '),
                'due' => Money::format((int) $summary?->dueCents),
                'hasDue' => (int) $summary?->dueCents > 0,
                'readyCount' => is_null($session) ? 0 : $readyUnits->where('table_session_id', $session->id)->count(),
                'isPaying' => (int) $summary?->inProgressCents > 0,
            ];
        }

        return $tables;
    }

    /**
     * @param  Collection<int, OrderItem>  $readyUnits
     * @return array<int, array<string, mixed>>
     */
    private function toDeliver(Collection $readyUnits): array
    {
        $rows = [];
        foreach ($readyUnits->groupBy(['order_id', 'line'])->flatten(1) as $units) {
            $unit = $units->firstOrFail();
            $rows[] = [
                'orderId' => $unit->order_id,
                'line' => $unit->line,
                'quantity' => $units->count(),
                'name' => $unit->name,
                'detail' => implode(', ', array_filter([...$unit->options, (string) $unit->note])),
                'table' => $unit->order->tableSession->diningTable->name,
                'nickname' => $unit->order->guest->nickname ?? 'mesa',
            ];
        }

        return $rows;
    }

    public function render(TableSessionService $tableSessionService, BillService $billService, KitchenService $kitchenService): View
    {
        $readyUnits = $kitchenService->toDeliver();
        $tables = $this->tables($readyUnits, $tableSessionService, $billService);

        return view('livewire.floor.tables', [
            'tables' => $tables,
            'openCount' => count(array_filter(array_column($tables, 'isOpen'))),
            'rows' => $this->toDeliver($readyUnits),
        ]);
    }
}
