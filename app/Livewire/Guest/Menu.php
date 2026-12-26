<?php

declare(strict_types=1);

namespace App\Livewire\Guest;

use App\Domain\BusinessRuleException;
use App\Domain\Money;
use App\Livewire\Concerns\GuardsActions;
use App\Livewire\Concerns\IdentifiesGuest;
use App\Services\Cart\CartService;
use App\Services\Menu\MenuService;
use App\Services\Orders\OrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Menu extends Component
{
    use GuardsActions;
    use IdentifiesGuest;

    #[Locked]
    public string $clientToken = '';

    #[Locked]
    public bool $canOrder = false;

    /** @var array<int|string, mixed> */
    public array $choices = [];

    /** @var array<int|string, mixed> */
    public array $quantities = [];

    /** @var array<int|string, mixed> */
    public array $notes = [];

    public function mount(string $qrToken, bool $canOrder, MenuService $menuService): void
    {
        $this->qrToken = $qrToken;
        $this->canOrder = $canOrder;
        $this->clientToken = Str::random(40);

        foreach ($menuService->categories() as $category) {
            foreach ($category->items as $item) {
                $this->quantities[$item->id] = 1;
                $this->notes[$item->id] = '';
                foreach ($item->optionGroups as $group) {
                    $this->choices[$item->id][$group->id] = $group->max_select > 1 ? [] : '';
                }
            }
        }
    }

    public function add(int $menuItemId, CartService $cartService): void
    {
        $added = $this->attempt(function () use ($menuItemId, $cartService): void {
            $optionIds = [];
            foreach (Arr::flatten(Arr::wrap($this->choices[$menuItemId] ?? [])) as $optionId) {
                if ($optionId !== '' && is_scalar($optionId)) {
                    $optionIds[] = (int) $optionId;
                }
            }
            $quantity = $this->quantities[$menuItemId] ?? 1;
            $note = $this->notes[$menuItemId] ?? '';

            $cartService->add(
                $this->requireGuest(),
                $menuItemId,
                $optionIds,
                is_string($note) ? $note : '',
                is_numeric($quantity) ? (int) $quantity : 0,
            );
        });

        if ($added) {
            $this->quantities[$menuItemId] = 1;
            $this->notes[$menuItemId] = '';
        }
    }

    public function remove(int $lineId, CartService $cartService): void
    {
        $this->attempt(fn () => $cartService->remove($this->requireGuest(), $lineId));
    }

    /**
     * Recusa por regra não criou nada, então o próximo envio leva token novo. Em falha de verdade não se sabe se
     * gravou: o token fica, e o reenvio não repete o pedido.
     */
    public function send(OrderService $orderService): void
    {
        $sent = $this->attempt(function () use ($orderService): void {
            try {
                $orderService->place($this->requireGuest(), $this->clientToken);
            } catch (BusinessRuleException $exception) {
                $this->clientToken = Str::random(40);

                throw $exception;
            }
        });

        if ($sent) {
            $this->clientToken = Str::random(40);
            $this->dispatch('bill-changed');
        }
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
                foreach ($item->optionGroups as $group) {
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
                        'rule' => $group->min_select > 0 ? "escolha {$group->min_select}" : "até {$group->max_select}, se quiser",
                        'isMultiple' => $group->max_select > 1,
                        'options' => $options,
                    ];
                }
                $items[] = [
                    'id' => $item->id,
                    'name' => $item->name,
                    'description' => $item->description,
                    'price' => Money::format($item->price_cents),
                    'isAvailable' => $item->is_available,
                    'groups' => $groups,
                ];
            }
            $categories[] = ['id' => $category->id, 'name' => $category->name, 'items' => $items];
        }

        return $categories;
    }

    public function render(MenuService $menuService, CartService $cartService): View
    {
        $guest = $this->canOrder ? $this->currentGuest() : null;

        return view('livewire.guest.menu', [
            'categories' => $this->categories($menuService),
            'cart' => is_null($guest) ? [] : $cartService->preview($guest),
        ]);
    }
}
