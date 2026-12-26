<?php

declare(strict_types=1);

namespace App\Services\Cart;

use App\Domain\BusinessRuleException;
use App\Domain\Money;
use App\Models\CartLine;
use App\Models\Guest;
use App\Models\MenuItem;
use Illuminate\Database\Eloquent\Collection;

/**
 * O carrinho mora no banco, nunca na sessão do Laravel (decisão 16 da arquitetura).
 */
final readonly class CartService
{
    /**
     * @param  array<int, int>  $optionIds
     *
     * @throws BusinessRuleException
     */
    public function add(Guest $guest, int $menuItemId, array $optionIds, string $note, int $quantity): CartLine
    {
        $line = $this->build($menuItemId, $optionIds, $note, $quantity);
        $line->guest_id = $guest->id;
        $line->save();

        return $line;
    }

    /**
     * Uma linha conferida, sem gravar: o carrinho do garçom mora na tela dele.
     *
     * @param  array<int, int>  $optionIds
     *
     * @throws BusinessRuleException
     */
    public function build(int $menuItemId, array $optionIds, string $note, int $quantity): CartLine
    {
        $this->ensureQuantity($quantity);
        $note = mb_trim((string) preg_replace('/[\s\p{C}]+/u', ' ', $note));
        if (mb_strlen($note) > 140) {
            throw new BusinessRuleException('A observação aceita até 140 letras.');
        }

        $menuItem = MenuItem::query()->with('optionGroups.options', 'category')->find($menuItemId);
        if (is_null($menuItem)) {
            throw new BusinessRuleException('Este item não existe no cardápio.');
        }
        $menuItem->unitPriceCents($optionIds);

        sort($optionIds);

        $line = new CartLine([
            'menu_item_id' => $menuItem->id,
            'option_ids' => $optionIds,
            'note' => $note === '' ? null : $note,
            'quantity' => $quantity,
        ]);

        return $line->setRelation('menuItem', $menuItem);
    }

    /**
     * @throws BusinessRuleException
     */
    public function changeQuantity(Guest $guest, int $lineId, int $quantity): void
    {
        $this->ensureQuantity($quantity);

        CartLine::query()->whereKey($lineId)->where('guest_id', $guest->id)->update(['quantity' => $quantity]);
    }

    public function remove(Guest $guest, int $lineId): void
    {
        CartLine::query()->whereKey($lineId)->where('guest_id', $guest->id)->delete();
    }

    /**
     * @return Collection<int, CartLine>
     */
    public function lines(Guest $guest): Collection
    {
        return CartLine::query()
            ->with('menuItem.optionGroups.options', 'menuItem.category')
            ->where('guest_id', $guest->id)
            ->orderBy('id')
            ->get();
    }

    /**
     * As linhas como a tela mostra. O preço é o de agora; a linha que deixou de valer traz o motivo.
     *
     * @param  Collection<int, CartLine>  $lines
     * @return array<int, array{id: int, name: string, options: string, note: ?string, quantity: int, total_cents: int, total: ?string, problem: ?string}>
     */
    public function preview(Collection $lines): array
    {
        $preview = [];
        foreach ($lines as $line) {
            $totalCents = 0;
            $problem = null;
            try {
                $totalCents = $line->menuItem->unitPriceCents($line->option_ids) * $line->quantity;
            } catch (BusinessRuleException $exception) {
                $problem = $exception->getMessage();
            }

            $preview[] = [
                'id' => $line->id,
                'name' => $line->menuItem->name,
                'options' => implode(', ', $line->menuItem->optionNames($line->option_ids)),
                'note' => $line->note,
                'quantity' => $line->quantity,
                'total_cents' => $totalCents,
                'total' => is_null($problem) ? Money::format($totalCents) : null,
                'problem' => $problem,
            ];
        }

        return $preview;
    }

    /**
     * @throws BusinessRuleException
     */
    private function ensureQuantity(int $quantity): void
    {
        $maximum = (int) config('seatpay.max_units_per_line');
        if ($quantity < 1 || $quantity > $maximum) {
            throw new BusinessRuleException("Escolha de 1 a {$maximum} unidades.");
        }
    }
}
