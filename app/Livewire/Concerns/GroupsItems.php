<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Domain\ItemStatusEnum;
use App\Domain\PaymentStatusEnum;
use App\Models\OrderItem;
use App\Models\TableSession;
use App\Services\Bill\BillService;

trait GroupsItems
{
    /**
     * As unidades que aparecem numa linha só: mesmo pedido, item, situação, dono e pagamento.
     *
     * @return array<string, non-empty-list<OrderItem>>
     */
    private function itemGroups(TableSession $session, BillService $billService): array
    {
        $groups = [];
        foreach ($billService->items($session) as $unit) {
            $key = implode('-', [$unit->order_id, $unit->line, $unit->status->value, (int) $unit->guest_id, $this->hold($unit), (int) $unit->payment_id]);
            $groups[$key][] = $unit;
        }

        return $groups;
    }

    private function hold(OrderItem $unit): string
    {
        return match (true) {
            $unit->status === ItemStatusEnum::Canceled => 'canceled',
            ! is_null($unit->bill_split_id) => 'split',
            $unit->payment?->status === PaymentStatusEnum::Approved => 'paid',
            $unit->payment?->status === PaymentStatusEnum::Refunding => 'refunding',
            ! is_null($unit->payment_id) => 'paying',
            default => '',
        };
    }
}
