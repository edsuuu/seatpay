<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Domain\BusinessRuleException;
use App\Domain\ItemStatusEnum;
use App\Domain\PaymentStatusEnum;
use App\Models\CartLine;
use App\Models\Guest;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\TableSession;
use App\Models\User;
use App\Services\Bill\BillService;
use App\Services\Cart\CartService;
use App\Services\Tables\SessionLock;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use JsonException;
use Throwable;

final readonly class OrderService
{
    public function __construct(
        private SessionLock $sessionLock,
        private CartService $cartService,
        private BillService $billService,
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
            $guest->ensureInside();

            $lines = $this->cartService->lines($guest);
            $existingOrder = Order::query()->where('client_token', $clientToken)->first();
            if (! is_null($existingOrder)) {
                if ($existingOrder->guest_id !== $guest->id || $lines->isNotEmpty()) {
                    throw new BusinessRuleException('Aquele pedido já foi enviado. Confira as linhas novas e envie de novo.');
                }

                return $existingOrder;
            }

            $requestHash = $this->hash($lines->map(fn (CartLine $line): array => $line->only('id', 'menu_item_id', 'option_ids', 'note', 'quantity'))->all());
            $order = $this->create($session, $lines, $clientToken, $requestHash, $guest);
            CartLine::query()->whereKey($lines->modelKeys())->delete();

            return $order;
        });
    }

    /**
     * Pedido que o garçom lança pela mesa: as unidades nascem sem dono, no canhoto da mesa.
     *
     * @param  array<int, array{menu_item_id: int, option_ids: array<int, int>, note: string, quantity: int}>  $lines
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function placeForTable(int $sessionId, User $waiter, array $lines, string $clientToken): Order
    {
        $requestHash = $this->hash([$sessionId, $lines]);

        return $this->sessionLock->run($sessionId, function (TableSession $session) use ($waiter, $lines, $clientToken, $requestHash): Order {
            $existingOrder = Order::query()->where('client_token', $clientToken)->first();
            if (! is_null($existingOrder)) {
                if (! hash_equals($existingOrder->request_hash, $requestHash)) {
                    throw new BusinessRuleException('Aquele pedido já foi enviado. Confira as linhas novas e envie de novo.');
                }

                return $existingOrder;
            }

            $cartLines = new Collection;
            foreach ($lines as $line) {
                $cartLines->push($this->cartService->build($line['menu_item_id'], $line['option_ids'], $line['note'], $line['quantity']));
            }

            return $this->create($session, $cartLines, $clientToken, $requestHash, $waiter);
        });
    }

    /**
     * Cancela uma unidade que ninguém pagou nem está pagando. Dentro de uma divisão, o preço sai das partes em
     * aberto. Se era o que faltava pagar, a trava fecha a comanda.
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function cancelItem(int $itemId, User $canceledBy, string $reason): OrderItem
    {
        $reason = mb_trim($reason);
        if ($reason === '' || mb_strlen($reason) > 140) {
            throw new BusinessRuleException('Escreva o motivo, em até 140 letras.');
        }
        $item = OrderItem::query()->findOrFail($itemId);

        $this->sessionLock->run($item->table_session_id, function () use ($item, $canceledBy, $reason): void {
            $item->refresh();
            if ($item->payment?->status === PaymentStatusEnum::Approved) {
                throw new BusinessRuleException("{$item->name} já foi pago. Estorne o pagamento antes de cancelar.");
            }
            if (! is_null($item->payment_id)) {
                throw new BusinessRuleException("{$item->name} está em pagamento ou em estorno. Espere terminar.");
            }
            if (! is_null($item->bill_split_id)) {
                $this->billService->removeFromSplit($item);
            }

            $canceled = OrderItem::query()
                ->whereKey($item->id)
                ->whereNull('payment_id')
                ->whereIn('status', ItemStatusEnum::Canceled->sources())
                ->update(['status' => ItemStatusEnum::Canceled, 'canceled_by' => $canceledBy->id, 'cancel_reason' => $reason]);
            if ($canceled === 0) {
                throw new BusinessRuleException("{$item->name} já estava cancelado.");
            }
        });
        Log::channel('seatpay')->info('[INFO] item canceled', ['order_item_id' => $item->id, 'user_id' => $canceledBy->id]);

        return $item->refresh();
    }

    /**
     * @param  Collection<int, CartLine>  $lines
     *
     * @throws BusinessRuleException
     */
    private function create(TableSession $session, Collection $lines, string $clientToken, string $requestHash, Guest|User $author): Order
    {
        if ($lines->isEmpty()) {
            throw new BusinessRuleException('Escolha ao menos um item.');
        }

        $guestId = $author instanceof Guest ? $author->id : null;
        $units = $this->units($session, $guestId, $lines);
        $order = Order::query()->create([
            'table_session_id' => $session->id,
            'guest_id' => $guestId,
            'user_id' => $author instanceof User ? $author->id : null,
            'client_token' => $clientToken,
            'request_hash' => $requestHash,
        ]);
        $order->items()->createMany($units);

        return $order;
    }

    /**
     * Confere tudo antes de criar qualquer coisa: um item esgotado derruba o pedido inteiro e diz qual é.
     *
     * @param  Collection<int, CartLine>  $lines
     * @return array<int, array<string, mixed>>
     *
     * @throws BusinessRuleException
     */
    private function units(TableSession $session, ?int $guestId, Collection $lines): array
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
                'guest_id' => $guestId,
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
     * @param  array<int, mixed>  $content
     *
     * @throws JsonException
     */
    private function hash(array $content): string
    {
        return hash('sha256', json_encode($content, JSON_THROW_ON_ERROR));
    }
}
