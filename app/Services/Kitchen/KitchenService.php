<?php

declare(strict_types=1);

namespace App\Services\Kitchen;

use App\Domain\ItemStatusEnum;
use App\Models\MenuItem;
use App\Models\OrderItem;
use App\Models\Station;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Cada mudança é um UPDATE que exige a situação de origem: zero linhas quer dizer que outra tela já mudou.
 */
final readonly class KitchenService
{
    /**
     * Quem trabalha numa estação só vê a dela. O gerente escolhe; sem escolha, abre a primeira.
     */
    public function stationFor(User $user, string $slug): Station
    {
        if (! is_null($user->station)) {
            return $user->station;
        }

        return Station::query()
            ->when($slug !== '', fn (Builder $query): Builder => $query->where('slug', $slug))
            ->orderBy('id')
            ->firstOrFail();
    }

    public function start(int $orderId, int $stationId): bool
    {
        return $this->move(OrderItem::query()->where('order_id', $orderId)->where('station_id', $stationId), ItemStatusEnum::Preparing);
    }

    public function ready(int $orderId, int $stationId): bool
    {
        return $this->move(OrderItem::query()->where('order_id', $orderId)->where('station_id', $stationId), ItemStatusEnum::Ready);
    }

    public function deliver(int $orderId, int $line): bool
    {
        return $this->move(OrderItem::query()->where('order_id', $orderId)->where('line', $line), ItemStatusEnum::Delivered);
    }

    /**
     * Esgotado ou de volta ao cardápio. Só mexe em item da estação de quem age: a do item ou, sem ela, a da categoria.
     */
    public function setAvailability(int $menuItemId, int $stationId, bool $isAvailable): bool
    {
        return MenuItem::query()
            ->whereKey($menuItemId)
            ->where('is_available', ! $isAvailable)
            ->where(fn (Builder $query): Builder => $query
                ->where('station_id', $stationId)
                ->orWhere(fn (Builder $query): Builder => $query
                    ->whereNull('station_id')
                    ->whereHas('category', fn (Builder $query): Builder => $query->where('station_id', $stationId))))
            ->update(['is_available' => $isAvailable]) > 0;
    }

    /**
     * @return Collection<int, OrderItem>
     */
    public function queue(int $stationId): Collection
    {
        return $this->items([ItemStatusEnum::Received, ItemStatusEnum::Preparing])->where('station_id', $stationId)->get();
    }

    /**
     * @return Collection<int, OrderItem>
     */
    public function toDeliver(): Collection
    {
        return $this->items([ItemStatusEnum::Ready])->get();
    }

    /**
     * @param  array<int, ItemStatusEnum>  $statuses
     * @return Builder<OrderItem>
     */
    private function items(array $statuses): Builder
    {
        return OrderItem::query()->with('order.guest', 'order.tableSession.diningTable')->whereIn('status', $statuses)->orderBy('id');
    }

    /**
     * @param  Builder<OrderItem>  $items
     */
    private function move(Builder $items, ItemStatusEnum $status): bool
    {
        return $items->whereIn('status', $status->sources())->update(['status' => $status]) > 0;
    }
}
