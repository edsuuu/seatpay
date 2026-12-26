<?php

declare(strict_types=1);

namespace App\Livewire\Station;

use App\Domain\BusinessRuleException;
use App\Livewire\Concerns\GuardsActions;
use App\Livewire\Concerns\StandsAtStation;
use App\Services\Kitchen\KitchenService;
use App\Services\Queries\FloorQuery;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class SoldOut extends Component
{
    use GuardsActions;
    use StandsAtStation;

    public function markSoldOut(int $menuItemId, KitchenService $kitchenService): void
    {
        $this->setAvailability($menuItemId, false, $kitchenService);
    }

    public function markAvailable(int $menuItemId, KitchenService $kitchenService): void
    {
        $this->setAvailability($menuItemId, true, $kitchenService);
    }

    private function setAvailability(int $menuItemId, bool $isAvailable, KitchenService $kitchenService): void
    {
        $this->attempt(function () use ($menuItemId, $isAvailable, $kitchenService): void {
            if (! $kitchenService->setAvailability($menuItemId, $this->stationId, $isAvailable)) {
                throw new BusinessRuleException('Nada mudou: outra tela já marcou, ou o item é de outra estação.');
            }
        });
        $this->dispatch('focus-on', target: "item-{$menuItemId}");
    }

    public function render(FloorQuery $floorQuery): View
    {
        return view('livewire.station.sold-out', [
            'items' => $floorQuery->stationItems($this->stationId),
            'stations' => $this->stationLinks('station.sold-out', $floorQuery),
            'boardUrl' => route('station.board', ['estacao' => $this->stationSlug]),
        ]);
    }
}
