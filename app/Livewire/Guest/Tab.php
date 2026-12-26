<?php

declare(strict_types=1);

namespace App\Livewire\Guest;

use App\Domain\ItemStatusEnum;
use App\Domain\Money;
use App\Domain\SessionStatusEnum;
use App\Livewire\Concerns\GuardsActions;
use App\Livewire\Concerns\IdentifiesGuest;
use App\Models\Guest;
use App\Models\OrderItem;
use App\Services\Bill\BillService;
use App\Services\Tables\TableSessionService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cookie;
use Livewire\Attributes\On;
use Livewire\Component;

#[On('bill-changed')]
final class Tab extends Component
{
    use GuardsActions;
    use IdentifiesGuest;

    public string $pin = '';

    public string $nickname = '';

    public function mount(string $qrToken): void
    {
        $this->qrToken = $qrToken;
    }

    /**
     * O cookie do aparelho nasce aqui e em nenhuma outra resposta.
     */
    public function join(TableSessionService $tableSessionService): void
    {
        $this->validate(['pin' => ['required', 'digits:4'], 'nickname' => ['required', 'string', 'max:20']]);

        $this->attempt(function () use ($tableSessionService): void {
            $secret = $tableSessionService->join($tableSessionService->tableAt($this->qrToken), $this->pin, $this->nickname);

            Cookie::queue(Cookie::make(
                name: (string) config('seatpay.guest_cookie'),
                value: $secret,
                minutes: (int) config('seatpay.guest_cookie_minutes'),
                httpOnly: true,
                sameSite: 'lax',
            ));
            $this->redirectRoute('table.show', $this->qrToken);
        });
    }

    /**
     * @return array<int, array{key: string, quantity: int, name: string, detail: string, mark: string, owner: string, total: string, status: string, statusLabel: string}>
     */
    private function rows(Guest $guest, BillService $billService): array
    {
        $marks = $billService->marks($guest->tableSession);
        $nicknames = $guest->tableSession->guests()->pluck('nickname', 'id');

        $rows = [];
        foreach ($billService->items($guest->tableSession)->groupBy(['order_id', 'line'])->flatten(1) as $units) {
            foreach ($units->groupBy(fn (OrderItem $unit): string => $unit->status->value) as $status => $sameStatus) {
                $unit = $sameStatus->firstOrFail();
                $rows[] = [
                    'key' => "{$unit->order_id}-{$unit->line}-{$status}",
                    'quantity' => $sameStatus->count(),
                    'name' => $unit->name,
                    'detail' => implode(', ', array_filter([...$unit->options, (string) $unit->note])),
                    'mark' => $marks[$unit->guest_id] ?? '',
                    'owner' => $nicknames[$unit->guest_id] ?? 'mesa',
                    'total' => Money::format((int) $sameStatus->sum('price_cents')),
                    'status' => $status,
                    'statusLabel' => ItemStatusEnum::from($status)->label(),
                ];
            }
        }

        return $rows;
    }

    public function render(BillService $billService, TableSessionService $tableSessionService): View
    {
        $table = $tableSessionService->tableAt($this->qrToken);
        $guest = $this->currentGuest();

        return view('livewire.guest.tab', [
            'tableName' => $table->name,
            'guestName' => $guest?->nickname,
            'pinForFriends' => $guest?->tableSession->pin,
            'isTableOpen' => $table->openSession()->exists(),
            'isInside' => $guest?->tableSession->status === SessionStatusEnum::Open,
            'isPaid' => $guest?->tableSession->status === SessionStatusEnum::Closed,
            'paidTotal' => Money::format((int) $guest?->tableSession->paid_cents),
            'rows' => is_null($guest) ? [] : $this->rows($guest, $billService),
        ]);
    }
}
