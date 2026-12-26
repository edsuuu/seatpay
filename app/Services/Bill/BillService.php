<?php

declare(strict_types=1);

namespace App\Services\Bill;

use App\Domain\BillSummary;
use App\Domain\GuestMark;
use App\Domain\ItemStatusEnum;
use App\Models\Guest;
use App\Models\OrderItem;
use App\Models\TableSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * A conta sai sempre das linhas: não existe coluna de saldo para sair de sincronia.
 */
final readonly class BillService
{
    public function summary(TableSession $session): BillSummary
    {
        return $this->summaries([$session->id])[$session->id];
    }

    /**
     * @param  array<int, int>  $sessionIds
     * @return array<int, BillSummary>
     */
    public function summaries(array $sessionIds): array
    {
        $units = array_fill_keys($sessionIds, []);
        $items = OrderItem::query()
            ->with('payment')
            ->whereIn('table_session_id', $sessionIds)
            ->where('status', '!=', ItemStatusEnum::Canceled)
            ->get();
        foreach ($items as $item) {
            $units[$item->table_session_id][] = ['price_cents' => $item->price_cents, 'payment_status' => $item->payment?->status];
        }

        return array_map(BillSummary::fromUnits(...), $units);
    }

    /**
     * @return Collection<int, OrderItem>
     */
    public function items(TableSession $session): Collection
    {
        return $session->items()->with('payment')->orderBy('id')->get();
    }

    /**
     * As unidades que ninguém pagou nem está pagando.
     *
     * @return Builder<OrderItem>
     */
    public function freeItems(TableSession $session): Builder
    {
        return OrderItem::query()
            ->where('table_session_id', $session->id)
            ->where('status', '!=', ItemStatusEnum::Canceled)
            ->whereNull('payment_id');
    }

    /**
     * @return array<int, string>
     */
    public function marks(TableSession $session): array
    {
        return GuestMark::all($session->guests()->get()->mapWithKeys(fn (Guest $guest): array => [$guest->id => $guest->nickname])->all());
    }
}
