<?php

declare(strict_types=1);

namespace App\Services\Queries;

use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\Station;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Só leitura, para a gerência: o cadastro inteiro, com o que foi arquivado no fim.
 */
final readonly class ManageQuery
{
    /**
     * @return Collection<int, MenuCategory>
     */
    public function categories(): Collection
    {
        return MenuCategory::query()
            ->with(['items' => fn (HasMany $query): HasMany => $query->orderByDesc('is_active')->orderBy('name')])
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, Station>
     */
    public function stations(): Collection
    {
        return Station::query()->orderBy('id')->get();
    }

    /**
     * @return Collection<int, DiningTable>
     */
    public function tables(): Collection
    {
        return DiningTable::query()->with('openSession')->orderByDesc('is_active')->orderBy('id')->get();
    }

    /**
     * @return Collection<int, DiningTable>
     */
    public function activeTables(): Collection
    {
        return DiningTable::query()->where('is_active', true)->orderBy('id')->get();
    }

    /**
     * @return Collection<int, User>
     */
    public function people(): Collection
    {
        return User::query()->with('station')->orderByDesc('is_active')->orderBy('name')->get();
    }
}
