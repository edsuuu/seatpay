<?php

declare(strict_types=1);

namespace App\Livewire\Manage;

use App\Domain\Money;
use App\Livewire\Concerns\GuardsActions;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Services\Manage\MenuEditService;
use App\Services\Queries\ManageQuery;
use Closure;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Menu extends Component
{
    use GuardsActions;

    #[Locked]
    public string $form = '';

    #[Locked]
    public int $recordId = 0;

    public string $name = '';

    public string $description = '';

    public string $price = '';

    public string $position = '';

    public string $categoryId = '';

    public string $stationId = '';

    /** @var array<int|string, mixed> */
    public array $groups = [];

    public function newCategory(): void
    {
        $this->show('category', 0);
        $this->position = (string) ((int) MenuCategory::query()->max('position') + 1);
    }

    public function editCategory(int $categoryId): void
    {
        $category = MenuCategory::query()->findOrFail($categoryId);
        $this->show('category', $category->id);
        $this->name = $category->name;
        $this->position = (string) $category->position;
        $this->stationId = (string) $category->station_id;
    }

    public function saveCategory(): void
    {
        $this->editing('category');
        $data = $this->validate([
            'name' => ['required', 'string', 'max:60'],
            'position' => ['required', 'integer', 'between:1,99'],
            'stationId' => ['required', 'integer', 'exists:stations,id'],
        ]);
        $isSaved = $this->attempt(fn () => MenuCategory::query()->updateOrCreate(['id' => $this->recordId === 0 ? null : $this->recordId], [
            'name' => $data['name'], 'position' => (int) $data['position'], 'station_id' => (int) $data['stationId'],
        ]));
        $this->closeWhen($isSaved);
    }

    public function archiveCategory(MenuEditService $menuEditService): void
    {
        $this->editing('category');
        $this->closeWhen($this->attempt(fn () => $menuEditService->archiveCategory($this->recordId)));
    }

    public function deleteCategory(MenuEditService $menuEditService): void
    {
        $this->editing('category');
        if ($this->attempt(fn () => $menuEditService->deleteCategory($this->recordId))) {
            $this->recordId = 0;
            $this->closeForm();
        }
    }

    public function newItem(int $categoryId): void
    {
        $this->show('item', 0);
        $this->categoryId = (string) $categoryId;
    }

    public function editItem(int $menuItemId): void
    {
        $item = MenuItem::query()->with('optionGroups.options')->findOrFail($menuItemId);
        $this->show('item', $item->id);
        $this->name = $item->name;
        $this->description = (string) $item->description;
        $this->price = Money::toTyped($item->price_cents);
        $this->categoryId = (string) $item->menu_category_id;
        $this->stationId = (string) $item->station_id;
        foreach ($item->optionGroups as $group) {
            $options = [];
            foreach ($group->options as $option) {
                $options[] = ['id' => $option->id, 'name' => $option->name, 'price' => Money::toTyped($option->price_delta_cents)];
            }
            $this->groups[] = ['id' => $group->id, 'name' => $group->name, 'min' => (string) $group->min_select, 'max' => (string) $group->max_select, 'options' => $options];
        }
    }

    public function addGroup(): void
    {
        $this->groups[] = ['id' => 0, 'name' => '', 'min' => '0', 'max' => '1', 'options' => [$this->blankOption()]];
    }

    public function removeGroup(int $groupIndex): void
    {
        unset($this->groups[$groupIndex]);
        $this->dispatch('focus-on', target: 'editor');
    }

    public function addOption(int $groupIndex): void
    {
        if (is_array($this->groups[$groupIndex]['options'] ?? null)) {
            $this->groups[$groupIndex]['options'][] = $this->blankOption();
        }
    }

    public function removeOption(int $groupIndex, int $optionIndex): void
    {
        if (is_array($this->groups[$groupIndex]['options'] ?? null)) {
            unset($this->groups[$groupIndex]['options'][$optionIndex]);
        }
    }

    public function saveItem(MenuEditService $menuEditService): void
    {
        $this->editing('item');
        $data = $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:200'],
            'price' => ['required', 'string', $this->priceRule(1)],
            'categoryId' => ['required', 'integer', 'exists:menu_categories,id'],
            'stationId' => ['nullable', 'integer', 'exists:stations,id'],
            'groups' => ['array', 'max:10'],
            'groups.*.name' => ['required', 'string', 'max:60'],
            'groups.*.min' => ['required', 'integer', 'between:0,20'],
            'groups.*.max' => ['required', 'integer', 'between:1,20'],
            'groups.*.options' => ['array', 'max:20'],
            'groups.*.options.*.name' => ['required', 'string', 'max:60'],
            'groups.*.options.*.price' => ['required', 'string', $this->priceRule(0)],
        ]);

        $attributes = [
            'menu_category_id' => (int) $data['categoryId'],
            'station_id' => (string) $data['stationId'] === '' ? null : (int) $data['stationId'],
            'name' => $data['name'],
            'description' => (string) $data['description'] === '' ? null : $data['description'],
            'price_cents' => (int) Money::parse($data['price']),
        ];
        $this->closeWhen($this->attempt(fn () => $menuEditService->saveItem($this->recordId, $attributes, $this->typedGroups())));
    }

    public function archiveItem(): void
    {
        $this->editing('item');
        $this->closeWhen($this->attempt(fn () => MenuItem::query()->whereKey($this->recordId)->update(['is_active' => false])));
    }

    public function restoreItem(): void
    {
        $this->editing('item');
        $this->closeWhen($this->attempt(fn () => MenuItem::query()->whereKey($this->recordId)->update(['is_active' => true])));
    }

    /**
     * O foco volta para o registro que se editava, ou para o alto da lista.
     */
    public function closeForm(): void
    {
        $target = $this->recordId === 0 ? 'list' : "{$this->form}-{$this->recordId}";
        $this->clear();
        $this->dispatch('focus-on', target: $target);
    }

    private function show(string $form, int $recordId): void
    {
        $this->clear();
        $this->form = $form;
        $this->recordId = $recordId;
        $this->dispatch('focus-on', target: 'editor');
    }

    /**
     * As ações confiam no registro aberto, então só valem no formulário dele.
     */
    private function editing(string $form): void
    {
        abort_unless($this->form === $form, 422);
    }

    private function clear(): void
    {
        $this->reset('form', 'recordId', 'name', 'description', 'price', 'position', 'categoryId', 'stationId', 'groups', 'notice');
        $this->resetValidation();
    }

    private function closeWhen(bool $isDone): void
    {
        if ($isDone) {
            $this->closeForm();
        }
    }

    /**
     * @return array{id: int, name: string, price: string}
     */
    private function blankOption(): array
    {
        return ['id' => 0, 'name' => '', 'price' => '0,00'];
    }

    /**
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private function priceRule(int $minimumCents): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($minimumCents): void {
            $cents = Money::parse(is_string($value) ? $value : '');
            if (is_null($cents)) {
                $fail('Escreva o valor em reais, como 32,50.');
            } elseif ($cents < $minimumCents) {
                $fail('O preço precisa ser maior que zero.');
            }
        };
    }

    /**
     * Já validados: aqui só ganham o tipo que o serviço pede.
     *
     * @return array<int, array{id: int, name: string, min_select: int, max_select: int, options: array<int, array{id: int, name: string, price_delta_cents: int}>}>
     */
    private function typedGroups(): array
    {
        $groups = [];
        foreach ($this->groups as $group) {
            $options = [];
            foreach ($group['options'] ?? [] as $option) {
                $options[] = ['id' => (int) ($option['id'] ?? 0), 'name' => $option['name'], 'price_delta_cents' => (int) Money::parse($option['price'])];
            }
            $groups[] = ['id' => (int) ($group['id'] ?? 0), 'name' => $group['name'], 'min_select' => (int) $group['min'], 'max_select' => (int) $group['max'], 'options' => $options];
        }

        return $groups;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function categories(ManageQuery $manageQuery): array
    {
        $categories = [];
        foreach ($manageQuery->categories() as $category) {
            $items = [];
            foreach ($category->items as $item) {
                $items[] = [
                    'id' => $item->id,
                    'name' => $item->name,
                    'price' => Money::format($item->price_cents),
                    'mark' => match (true) {
                        ! $item->is_active => 'arquivado',
                        ! $item->is_available => 'esgotado',
                        default => '',
                    },
                ];
            }
            $categories[] = ['id' => $category->id, 'name' => $category->name, 'items' => $items];
        }

        return $categories;
    }

    public function render(ManageQuery $manageQuery): View
    {
        $categories = $this->categories($manageQuery);
        $item = $this->form === 'item' && $this->recordId > 0 ? MenuItem::query()->find($this->recordId) : null;

        return view('livewire.manage.menu', [
            'categories' => $categories,
            'categoryNames' => array_column($categories, 'name', 'id'),
            'stationNames' => $manageQuery->stations()->pluck('name', 'id')->all(),
            'isArchived' => $item?->is_active === false,
        ]);
    }
}
