<?php

declare(strict_types=1);

namespace App\Services\Manage;

use App\Domain\BusinessRuleException;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Option;
use App\Models\OptionGroup;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * O pedido copia nome, opções e preço do item, então editar ou apagar aqui nunca muda comanda antiga.
 */
final readonly class MenuEditService
{
    /**
     * Grava o item com os grupos e as opções. O que saiu da lista é apagado.
     *
     * @param  array{menu_category_id: int, station_id: ?int, name: string, description: ?string, price_cents: int}  $attributes
     * @param  array<int, array{id: int, name: string, min_select: int, max_select: int, options: array<int, array{id: int, name: string, price_delta_cents: int}>}>  $groups
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function saveItem(int $menuItemId, array $attributes, array $groups): MenuItem
    {
        foreach ($groups as $group) {
            if ($group['min_select'] > $group['max_select'] || $group['max_select'] > count($group['options'])) {
                throw new BusinessRuleException("Em {$group['name']}, o mínimo não passa do máximo, e o máximo não passa do número de opções.");
            }
        }

        return DB::transaction(function () use ($menuItemId, $attributes, $groups): MenuItem {
            $item = $menuItemId === 0 ? new MenuItem : MenuItem::query()->findOrFail($menuItemId);
            $item->fill($attributes)->save();

            $keptIds = [];
            foreach ($groups as ['id' => $groupId, 'options' => $options, 'name' => $name, 'min_select' => $minimum, 'max_select' => $maximum]) {
                $group = $item->optionGroups()->findOrNew($groupId);
                $group->fill(['name' => $name, 'min_select' => $minimum, 'max_select' => $maximum])->save();
                $this->saveOptions($group, $options);
                $keptIds[] = $group->id;
            }

            $removedIds = $item->optionGroups()->whereNotIn('id', $keptIds)->pluck('id');
            Option::query()->whereIn('option_group_id', $removedIds)->delete();
            OptionGroup::query()->whereIn('id', $removedIds)->delete();

            return $item;
        });
    }

    /**
     * Categoria não tem coluna de arquivada: sem item ativo, ela já não aparece para o cliente.
     */
    public function archiveCategory(int $categoryId): void
    {
        MenuItem::query()->where('menu_category_id', $categoryId)->update(['is_active' => false]);
    }

    /**
     * @throws BusinessRuleException
     */
    public function deleteCategory(int $categoryId): void
    {
        $category = MenuCategory::query()->findOrFail($categoryId);
        if ($category->items()->exists()) {
            throw new BusinessRuleException('Esta categoria tem itens. Mude os itens de categoria ou arquive todos.');
        }

        $category->delete();
    }

    /**
     * @param  array<int, array{id: int, name: string, price_delta_cents: int}>  $options
     */
    private function saveOptions(OptionGroup $group, array $options): void
    {
        $keptIds = [];
        foreach ($options as ['id' => $optionId, 'name' => $name, 'price_delta_cents' => $priceDeltaCents]) {
            $option = $group->options()->findOrNew($optionId);
            $option->fill(['name' => $name, 'price_delta_cents' => $priceDeltaCents])->save();
            $keptIds[] = $option->id;
        }
        $group->options()->whereNotIn('id', $keptIds)->delete();
    }
}
