<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Services\Kitchen\KitchenService;
use App\Services\Queries\FloorQuery;
use Livewire\Attributes\Locked;

trait StandsAtStation
{
    use IdentifiesStaff;

    #[Locked]
    public int $stationId = 0;

    #[Locked]
    public string $stationName = '';

    #[Locked]
    public string $stationSlug = '';

    /**
     * Quem trabalha numa estação só vê a dela; o gerente escolhe pelo endereço (?estacao=bar).
     */
    public function mount(KitchenService $kitchenService): void
    {
        $station = $kitchenService->stationFor($this->staff(), request()->string('estacao')->toString());
        $this->stationId = $station->id;
        $this->stationName = $station->name;
        $this->stationSlug = $station->slug;
    }

    /**
     * As outras estações, só para quem não é de nenhuma: o gerente.
     *
     * @return array<int, array{name: string, url: string, isCurrent: bool}>
     */
    private function stationLinks(string $route, FloorQuery $floorQuery): array
    {
        $links = [];
        foreach ($this->staff()->isManager() ? $floorQuery->stations() : [] as $station) {
            $links[] = ['name' => $station->name, 'url' => route($route, ['estacao' => $station->slug]), 'isCurrent' => $station->id === $this->stationId];
        }

        return $links;
    }
}
