<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Domain\BusinessRuleException;
use App\Domain\ItemStatusEnum;
use App\Models\CartLine;
use App\Models\Guest;
use App\Models\Order;
use App\Models\TableSession;
use App\Services\Cart\CartService;
use App\Services\Tables\SessionLock;
use Illuminate\Database\Eloquent\Collection;
use JsonException;
use Throwable;

final readonly class OrderService
{
    public function __construct(
        private SessionLock $sessionLock,
        private CartService $cartService,
    ) {}

    /**
     * Transforma o carrinho do aparelho em pedido, uma linha por unidade. Token já usado com carrinho vazio é
     * reenvio e devolve o pedido que existe. Com carrinho cheio é conteúdo novo, porque o envio apaga as
     * linhas que leu na mesma transação: recusa, para nunca dar pedido velho como sucesso.
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function place(Guest $guest, string $clientToken): Order
    {
        return $this->sessionLock->run($guest->table_session_id, function (TableSession $session) use ($guest, $clientToken): Order {
            if (Guest::query()->whereKey($guest->id)->whereNull('revoked_at')->doesntExist()) {
                throw new BusinessRuleException('Este aparelho saiu da comanda. Chame o garçom.');
            }

            $lines = $this->cartService->lines($guest);
            $existingOrder = Order::query()->where('client_token', $clientToken)->first();
            if (! is_null($existingOrder)) {
                if ($existingOrder->guest_id !== $guest->id || $lines->isNotEmpty()) {
                    throw new BusinessRuleException('Aquele pedido já foi enviado. Confira as linhas novas e envie de novo.');
                }

                return $existingOrder;
            }
            if ($lines->isEmpty()) {
                throw new BusinessRuleException('Escolha ao menos um item.');
            }

            $units = $this->units($session, $guest, $lines);
            $order = Order::query()->create([
                'table_session_id' => $session->id,
                'guest_id' => $guest->id,
                'client_token' => $clientToken,
                'request_hash' => $this->requestHash($lines),
            ]);
            $order->items()->createMany($units);
            CartLine::query()->whereKey($lines->modelKeys())->delete();

            return $order;
        });
    }

    /**
     * Confere tudo antes de criar qualquer coisa: um item esgotado derruba o pedido inteiro e diz qual é.
     *
     * @param  Collection<int, CartLine>  $lines
     * @return array<int, array<string, mixed>>
     *
     * @throws BusinessRuleException
     */
    private function units(TableSession $session, Guest $guest, Collection $lines): array
    {
        $maximum = (int) config('seatpay.max_units_per_order');
        if ((int) $lines->sum('quantity') > $maximum) {
            throw new BusinessRuleException("Um pedido leva até {$maximum} unidades. Envie em duas vezes.");
        }

        $units = [];
        foreach ($lines->values() as $index => $line) {
            $unit = [
                'table_session_id' => $session->id,
                'menu_item_id' => $line->menu_item_id,
                'station_id' => $line->menuItem->stationId(),
                'guest_id' => $guest->id,
                'line' => $index + 1,
                'name' => $line->menuItem->name,
                'options' => $line->menuItem->optionNames($line->option_ids),
                'note' => $line->note,
                'price_cents' => $line->menuItem->unitPriceCents($line->option_ids),
                'status' => ItemStatusEnum::Received,
            ];
            array_push($units, ...array_fill(0, $line->quantity, $unit));
        }

        return $units;
    }

    /**
     * @param  Collection<int, CartLine>  $lines
     *
     * @throws JsonException
     */
    private function requestHash(Collection $lines): string
    {
        $content = $lines->map(fn (CartLine $line): array => [$line->id, $line->menu_item_id, $line->option_ids, $line->note, $line->quantity]);

        return hash('sha256', json_encode($content->all(), JSON_THROW_ON_ERROR));
    }
}
