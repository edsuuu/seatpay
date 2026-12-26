<?php

declare(strict_types=1);

namespace App\Services\Queries;

use App\Models\MenuItem;
use App\Models\Station;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Só leitura, para a cozinha e o salão.
 */
final readonly class FloorQuery
{
    /**
     * O que a estação prepara: o item dela ou, sem estação própria, o da categoria dela.
     *
     * @return Collection<int, MenuItem>
     */
    public function stationItems(int $stationId): Collection
    {
        return MenuItem::query()
            ->where('is_active', true)
            ->where(fn (Builder $query): Builder => $query
                ->where('station_id', $stationId)
                ->orWhere(fn (Builder $query): Builder => $query
                    ->whereNull('station_id')
                    ->whereHas('category', fn (Builder $query): Builder => $query->where('station_id', $stationId))))
            ->orderBy('is_available')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, Station>
     */
    public function stations(): Collection
    {
        return Station::query()->orderBy('id')->get();
    }
}
