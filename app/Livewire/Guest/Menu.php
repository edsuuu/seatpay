<?php

declare(strict_types=1);

namespace App\Livewire\Guest;

use App\Domain\BusinessRuleException;
use App\Domain\Money;
use App\Livewire\Concerns\GuardsActions;
use App\Livewire\Concerns\IdentifiesGuest;
use App\Livewire\Concerns\PicksDishes;
use App\Services\Cart\CartService;
use App\Services\Menu\MenuService;
use App\Services\Orders\OrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Menu extends Component
{
    use GuardsActions;
    use IdentifiesGuest;
    use PicksDishes;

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

    public function mount(string $qrToken, bool $canOrder): void
    {
        $this->qrToken = $qrToken;
        $this->canOrder = $canOrder;
        $this->startsOpen = ! $canOrder || $this->currentGuest()?->tableSession->items()->exists() !== true;
        $this->clientToken = Str::random(40);
    }

    public function add(int $menuItemId, CartService $cartService): void
    {
        $this->wasSent = false;
        $this->noticeAt = "dish-{$menuItemId}";
        $added = $this->attempt(function () use ($menuItemId, $cartService): void {
            $cartService->add(
                $this->requireGuest(),
                $menuItemId,
                $this->chosenOptionIds($menuItemId),
                $this->chosenNote($menuItemId),
                $this->quantity($menuItemId),
            );
        });

        if ($added) {
            $this->forgetChoice($menuItemId);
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

    public function render(MenuService $menuService, CartService $cartService): View
    {
        $guest = $this->canOrder ? $this->currentGuest() : null;
        $cart = is_null($guest) ? [] : $cartService->preview($cartService->lines($guest));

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
