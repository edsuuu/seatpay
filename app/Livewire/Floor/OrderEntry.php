<?php

declare(strict_types=1);

namespace App\Livewire\Floor;

use App\Domain\BusinessRuleException;
use App\Domain\Money;
use App\Livewire\Concerns\GuardsActions;
use App\Livewire\Concerns\IdentifiesStaff;
use App\Livewire\Concerns\PicksDishes;
use App\Models\CartLine;
use App\Models\DiningTable;
use App\Services\Cart\CartService;
use App\Services\Menu\MenuService;
use App\Services\Orders\OrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * O garçom lança numa tela só, então as linhas moram nela, e não no banco como as do cliente.
 */
final class OrderEntry extends Component
{
    use GuardsActions;
    use IdentifiesStaff;
    use PicksDishes;

    #[Locked]
    public int $tableId = 0;

    #[Locked]
    public int $sessionId = 0;

    #[Locked]
    public string $tableName = '';

    #[Locked]
    public string $clientToken = '';

    #[Locked]
    public string $noticeAt = 'cart';

    /** @var array<int, array{menu_item_id: int, option_ids: array<int, int>, note: string, quantity: int}> */
    #[Locked]
    public array $lines = [];

    public function mount(string $tableId): void
    {
        $table = DiningTable::query()->where('is_active', true)->with('openSession')->findOrFail((int) $tableId);
        $this->tableId = $table->id;
        $this->tableName = $table->name;
        $this->sessionId = (int) $table->openSession?->id;
        $this->clientToken = Str::random(40);
    }

    public function add(int $menuItemId, CartService $cartService): void
    {
        $this->noticeAt = "dish-{$menuItemId}";
        $added = $this->attempt(function () use ($menuItemId, $cartService): void {
            $line = $cartService->build($menuItemId, $this->chosenOptionIds($menuItemId), $this->chosenNote($menuItemId), $this->quantity($menuItemId));
            $this->lines[] = ['menu_item_id' => $menuItemId, 'option_ids' => $line->option_ids, 'note' => (string) $line->note, 'quantity' => $line->quantity];
        });

        if ($added) {
            $this->forgetChoice($menuItemId);
            $this->dispatch('line-added', id: $menuItemId);
            $this->dispatch('focus-on', target: "dish-{$menuItemId}");
        }
    }

    public function changeQuantity(int $lineId, int $quantity): void
    {
        if (isset($this->lines[$lineId]) && $quantity >= 1 && $quantity <= (int) config('seatpay.max_units_per_line')) {
            $this->lines[$lineId]['quantity'] = $quantity;
        }
    }

    public function remove(int $lineId): void
    {
        unset($this->lines[$lineId]);
        $this->dispatch('focus-on', target: 'menu');
    }

    /**
     * Recusa por regra não criou nada, então o próximo envio leva token novo. Em falha de verdade o token fica, e o
     * reenvio não repete o pedido.
     */
    public function send(OrderService $orderService): void
    {
        $this->noticeAt = 'cart';
        $sent = $this->attempt(function () use ($orderService): void {
            try {
                $orderService->placeForTable($this->sessionId, $this->staff(), array_values($this->lines), $this->clientToken);
            } catch (BusinessRuleException $exception) {
                $this->clientToken = Str::random(40);

                throw $exception;
            }
        });

        if ($sent) {
            $this->redirectRoute('floor.tables.show', $this->tableId);
        }
    }

    /**
     * @return Collection<int, CartLine>
     */
    private function cartLines(): Collection
    {
        $cartLines = new Collection;
        foreach ($this->lines as $index => $line) {
            $cartLine = new CartLine($line);
            $cartLine->setAttribute('id', $index);
            $cartLines->push($cartLine);
        }

        return $cartLines->load('menuItem.optionGroups.options', 'menuItem.category');
    }

    public function render(MenuService $menuService, CartService $cartService): View
    {
        $cart = $cartService->preview($this->cartLines());

        return view('livewire.floor.order-entry', [
            'canOrder' => $this->sessionId > 0,
            'categories' => $this->categories($menuService),
            'cart' => $cart,
            'canSend' => array_filter(array_column($cart, 'problem')) === [],
            'cartCount' => array_sum(array_column($cart, 'quantity')),
            'cartTotal' => Money::format(array_sum(array_column($cart, 'total_cents'))),
            'maxQuantity' => (int) config('seatpay.max_units_per_line'),
        ]);
    }
}
