<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Domain\ItemStatusEnum;
use App\Domain\Money;
use App\Models\TableSession;
use App\Services\Bill\BillService;
use App\Services\Orders\OrderService;

/**
 * Os itens da comanda vistos pela equipe, com o cancelamento, que salão e caixa fazem do mesmo jeito.
 */
trait CancelsItems
{
    use GroupsItems;

    /** @var array<int|string, mixed> */
    public array $reasons = [];

    /**
     * Uma unidade por vez, com motivo.
     */
    public function cancelItem(int $itemId, OrderService $orderService): void
    {
        $reason = $this->reasons["item-{$itemId}"] ?? '';
        $canceled = $this->attempt(fn () => $orderService->cancelItem($itemId, $this->staff(), is_string($reason) ? $reason : ''));
        if ($canceled) {
            unset($this->reasons["item-{$itemId}"]);
            $this->dispatch('bill-changed');
            $this->dispatch('focus-on', target: 'items');
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function itemRows(TableSession $session, bool $isOpen, BillService $billService): array
    {
        $marks = $billService->marks($session);
        $nicknames = $session->guests()->pluck('nickname', 'id');

        $rows = [];
        foreach ($this->itemGroups($session, $billService) as $key => $units) {
            $unit = $units[0];
            $hold = $this->hold($unit);
            $payer = $nicknames[$unit->payment?->guest_id] ?? 'caixa';
            $rows[] = [
                'key' => $key,
                'quantity' => count($units),
                'name' => $unit->name,
                'detail' => implode(', ', array_filter([...$unit->options, (string) $unit->note, (string) $unit->cancel_reason])),
                'mark' => $marks[$unit->guest_id] ?? '',
                'owner' => $nicknames[$unit->guest_id] ?? '',
                'isMine' => false,
                'canClaim' => false,
                'unitId' => $unit->id,
                'orderId' => $unit->order_id,
                'line' => $unit->line,
                'total' => Money::format(count($units) * $unit->price_cents),
                'status' => $unit->status->value,
                'statusLabel' => $unit->status->label(),
                'hold' => $hold,
                'holdLabel' => match ($hold) {
                    'paid' => "pago por {$payer}",
                    'paying' => "{$payer} está pagando",
                    'refunding' => 'em estorno',
                    'split' => 'na divisão',
                    default => '',
                },
                'canDeliver' => $isOpen && $unit->status === ItemStatusEnum::Ready,
                'canCancel' => $isOpen && in_array($hold, ['', 'split'], true),
            ];
        }

        return $rows;
    }
}
