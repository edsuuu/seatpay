<?php

declare(strict_types=1);

namespace App\Livewire\Guest;

use App\Domain\BusinessRuleException;
use App\Domain\Money;
use App\Livewire\Concerns\GuardsActions;
use App\Livewire\Concerns\IdentifiesGuest;
use App\Models\OptionGroup;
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

    #[Locked]
    public bool $startsOpen = true;

    #[Locked]
    public bool $wasSent = false;

    #[Locked]
    public string $noticeAt = 'cart';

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
        $this->startsOpen = ! $canOrder || $this->currentGuest()?->tableSession->items()->exists() !== true;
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
        $this->wasSent = false;
        $this->noticeAt = "dish-{$menuItemId}";
        $added = $this->attempt(function () use ($menuItemId, $cartService): void {
            $note = $this->notes[$menuItemId] ?? '';

            $cartService->add(
                $this->requireGuest(),
                $menuItemId,
                $this->chosenOptionIds($menuItemId),
                is_string($note) ? $note : '',
                $this->quantity($menuItemId),
            );
        });

        if ($added) {
            $this->quantities[$menuItemId] = 1;
            $this->notes[$menuItemId] = '';
            $this->dispatch('line-added', id: $menuItemId);
            $this->dispatch('focus-on', target: "dish-{$menuItemId}");
        }
    }

    public function changeQuantity(int $lineId, int $quantity, CartService $cartService): void
    {
        $this->noticeAt = 'cart';
        $this->attempt(fn () => $cartService->changeQuantity($this->requireGuest(), $lineId, $quantity));
    }

    public function remove(int $lineId, CartService $cartService): void
    {
        $removed = $this->attempt(fn () => $cartService->remove($this->requireGuest(), $lineId));
        if ($removed) {
            $this->dispatch('focus-on', target: 'menu');
        }
    }

    /**
     * Recusa por regra não criou nada, então o próximo envio leva token novo. Em falha de verdade não se sabe se
     * gravou: o token fica, e o reenvio não repete o pedido.
     */
    public function send(OrderService $orderService): void
    {
        $this->noticeAt = 'cart';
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
            $this->wasSent = true;
            $this->dispatch('bill-changed');
            $this->dispatch('order-sent');
            $this->dispatch('focus-on', target: 'sent');
        }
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
                foreach ($item->optionGroups as $group) {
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

    public function render(MenuService $menuService, CartService $cartService): View
    {
        $guest = $this->canOrder ? $this->currentGuest() : null;
        $cart = is_null($guest) ? [] : $cartService->preview($guest);

        return view('livewire.guest.menu', [
            'categories' => $this->categories($menuService),
            'cart' => $cart,
            'canSend' => array_filter(array_column($cart, 'problem')) === [],
            'cartCount' => array_sum(array_column($cart, 'quantity')),
            'cartTotal' => Money::format(array_sum(array_column($cart, 'total_cents'))),
            'maxQuantity' => (int) config('seatpay.max_units_per_line'),
        ]);
    }
}
