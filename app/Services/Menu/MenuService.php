<?php

declare(strict_types=1);

namespace App\Services\Menu;

use App\Models\MenuCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

final readonly class MenuService
{
    /**
     * O cardápio pronto para a comanda: só item ativo; o esgotado aparece, marcado.
     *
     * @return Collection<int, MenuCategory>
     */
    public function categories(): Collection
    {
        return MenuCategory::query()
            ->whereHas('items', fn (Builder $query): Builder => $query->where('is_active', true))
            ->with([
                'items' => fn (HasMany $query): HasMany => $query->where('is_active', true)->orderBy('name'),
                'items.optionGroups.options',
            ])
            ->orderBy('position')
            ->get();
    }
}
