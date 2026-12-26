<?php

declare(strict_types=1);

namespace App\Livewire\Floor;

use App\Domain\Money;
use App\Livewire\Concerns\GuardsActions;
use App\Models\User;
use App\Services\Bill\BillService;
use App\Services\Kitchen\KitchenService;
use App\Services\Tables\TableSessionService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

final class Tables extends Component
{
    use GuardsActions;

    public function open(int $tableId, TableSessionService $tableSessionService): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        $this->attempt(fn () => $tableSessionService->open($tableId, $user));
    }

    public function deliver(int $orderId, int $line, KitchenService $kitchenService): void
    {
        $this->attempt(fn (): bool => $kitchenService->deliver($orderId, $line));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tables(TableSessionService $tableSessionService, BillService $billService): array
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
                'url' => route('table.show', $diningTable->qr_token),
                'isOpen' => ! is_null($session),
                'pin' => $session?->pin,
                'people' => $session?->guests->pluck('nickname')->implode(', '),
                'total' => Money::format((int) $summary?->totalCents),
                'due' => Money::format((int) $summary?->dueCents),
                'isPaying' => (int) $summary?->inProgressCents > 0,
            ];
        }

        return $tables;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function toDeliver(KitchenService $kitchenService): array
    {
        $rows = [];
        foreach ($kitchenService->toDeliver()->groupBy(['order_id', 'line'])->flatten(1) as $units) {
            $unit = $units->firstOrFail();
            $rows[] = [
                'orderId' => $unit->order_id,
                'line' => $unit->line,
                'quantity' => $units->count(),
                'name' => $unit->name,
                'table' => $unit->order->tableSession->diningTable->name,
                'nickname' => $unit->order->guest->nickname ?? 'mesa',
            ];
        }

        return $rows;
    }

    public function render(TableSessionService $tableSessionService, BillService $billService, KitchenService $kitchenService): View
    {
        return view('livewire.floor.tables', [
            'tables' => $this->tables($tableSessionService, $billService),
            'rows' => $this->toDeliver($kitchenService),
        ]);
    }
}
