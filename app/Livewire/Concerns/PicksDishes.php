<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Domain\Money;
use App\Models\OptionGroup;
use App\Services\Menu\MenuService;
use Illuminate\Support\Arr;

/**
 * O cardápio com opções, quantidade e observação, igual para o cliente e para o garçom.
 */
trait PicksDishes
{
    /** @var array<int|string, mixed> */
    public array $choices = [];

    /** @var array<int|string, mixed> */
    public array $quantities = [];

    /** @var array<int|string, mixed> */
    public array $notes = [];

    private function forgetChoice(int $menuItemId): void
    {
        $this->quantities[$menuItemId] = 1;
        $this->notes[$menuItemId] = '';
    }

    private function chosenNote(int $menuItemId): string
    {
        $note = $this->notes[$menuItemId] ?? '';

        return is_string($note) ? $note : '';
    }

    /**
     * @return array<int, int>
     */
    private function chosenOptionIds(int $menuItemId): array
    {
        $optionIds = [];
        foreach (Arr::flatten(Arr::wrap($this->choices[$menuItemId] ?? [])) as $optionId) {
            if ($optionId !== '' && is_scalar($optionId)) {
                $optionIds[] = (int) $optionId;
            }
        }

        return $optionIds;
    }

    private function quantity(int $menuItemId): int
    {
        $quantity = $this->quantities[$menuItemId] ?? 1;

        return is_numeric($quantity) ? (int) $quantity : 0;
    }

    private function rule(OptionGroup $group): string
    {
        if ($group->min_select === $group->max_select) {
            return "escolha {$group->min_select}";
        }

        return $group->min_select > 0 ? "escolha de {$group->min_select} a {$group->max_select}" : "até {$group->max_select}, se quiser";
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function categories(MenuService $menuService): array
    {
        $categories = [];
        foreach ($menuService->categories() as $category) {
            $items = [];
            foreach ($category->items as $item) {
                $groups = [];
                $chosenIds = $this->chosenOptionIds($item->id);
                $unitCents = $item->price_cents;
                $this->quantities[$item->id] ??= 1;
                $this->notes[$item->id] ??= '';
                foreach ($item->optionGroups as $group) {
                    $this->choices[$item->id][$group->id] ??= $group->max_select > 1 ? [] : '';
                    $unitCents += (int) $group->options->whereIn('id', $chosenIds)->sum('price_delta_cents');
                    $options = [];
                    foreach ($group->options as $option) {
                        $options[] = [
                            'id' => $option->id,
                            'name' => $option->name,
                            'extra' => $option->price_delta_cents > 0 ? '+ '.Money::format($option->price_delta_cents) : '',
                        ];
                    }
                    $groups[] = [
                        'id' => $group->id,
                        'name' => $group->name,
                        'rule' => $this->rule($group),
                        'isMultiple' => $group->max_select > 1,
                        'options' => $options,
                    ];
                }
                $items[] = [
                    'id' => $item->id,
                    'name' => $item->name,
                    'description' => $item->description,
                    'price' => Money::format($item->price_cents),
                    'chosenPrice' => Money::format($unitCents * max(1, min((int) config('seatpay.max_units_per_line'), $this->quantity($item->id)))),
                    'isAvailable' => $item->is_available,
                    'groups' => $groups,
                ];
            }
            $categories[] = ['id' => $category->id, 'name' => $category->name, 'items' => $items];
        }

        return $categories;
    }
}
