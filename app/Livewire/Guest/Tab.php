<?php

declare(strict_types=1);

namespace App\Livewire\Guest;

use App\Domain\ItemStatusEnum;
use App\Domain\Money;
use App\Domain\PaymentStatusEnum;
use App\Domain\SessionStatusEnum;
use App\Livewire\Concerns\GuardsActions;
use App\Livewire\Concerns\IdentifiesGuest;
use App\Models\Guest;
use App\Models\OrderItem;
use App\Services\Bill\BillService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\QrCodeService;
use App\Services\Tables\TableSessionService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cookie;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

#[On('bill-changed')]
final class Tab extends Component
{
    use GuardsActions;
    use IdentifiesGuest;

    public string $pin = '';

    public string $nickname = '';

    #[Locked]
    public int $claimedUnitId = 0;

    /**
     * Abrir a comanda resolve o Pix vencido, mesmo com o agendador parado.
     */
    public function mount(string $qrToken, PaymentService $paymentService): void
    {
        $this->qrToken = $qrToken;

        $session = $this->currentGuest()?->tableSession;
        if (! is_null($session)) {
            $paymentService->syncOverdue($session);
        }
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
     * @param  int  $seenOwnerId  o dono que a tela mostrava; zero é a unidade sem dono
     */
    public function claim(int $unitId, int $seenOwnerId, BillService $billService): void
    {
        $claimed = $this->attempt(function () use ($unitId, $seenOwnerId, $billService): void {
            $billService->claimItem($this->requireGuest(), $unitId, $seenOwnerId === 0 ? null : $seenOwnerId);
        });

        if ($claimed) {
            $this->claimedUnitId = $unitId;
            $this->dispatch('bill-changed');
            $this->dispatch('focus-on', target: 'claimed');
        }
    }

    /**
     * Uma linha por pedido, item, situação, dono e quem segura: tocar leva uma unidade por vez.
     *
     * @return array<int, array<string, mixed>>
     */
    private function rows(Guest $guest, bool $isOpen, BillService $billService): array
    {
        $marks = $billService->marks($guest->tableSession);
        $nicknames = $guest->tableSession->guests()->pluck('nickname', 'id');

        $groups = [];
        foreach ($billService->items($guest->tableSession) as $unit) {
            $key = implode('-', [$unit->order_id, $unit->line, $unit->status->value, (int) $unit->guest_id, $this->hold($unit), (int) $unit->payment_id]);
            $groups[$key][] = $unit;
        }

        $rows = [];
        foreach ($groups as $key => $units) {
            $unit = $units[0];
            $hold = $this->hold($unit);
            $payer = $unit->payment?->guest_id === $guest->id ? 'você' : $nicknames[$unit->payment?->guest_id] ?? 'caixa';
            $rows[] = [
                'key' => $key,
                'quantity' => count($units),
                'name' => $unit->name,
                'detail' => implode(', ', array_filter([...$unit->options, (string) $unit->note])),
                'mark' => $marks[$unit->guest_id] ?? '',
                'owner' => $nicknames[$unit->guest_id] ?? '',
                'ownerId' => (int) $unit->guest_id,
                'isMine' => $unit->guest_id === $guest->id,
                'unitId' => $unit->id,
                'canClaim' => $isOpen && $hold === '' && $unit->guest_id !== $guest->id,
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
                'focus' => in_array($this->claimedUnitId, array_column($units, 'id'), true) ? 'claimed' : null,
            ];
        }

        return $rows;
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

    public function render(BillService $billService, TableSessionService $tableSessionService, QrCodeService $qrCodeService): View
    {
        $table = $tableSessionService->tableAt($this->qrToken);
        $guest = $this->currentGuest();
        $isInside = $guest?->tableSession->status === SessionStatusEnum::Open;
        $dueCents = is_null($guest) ? 0 : $billService->summary($guest->tableSession)->dueCents;
        $rows = is_null($guest) ? [] : $this->rows($guest, $isInside, $billService);
        $address = route('table.show', $this->qrToken);

        return view('livewire.guest.tab', [
            'tableName' => $table->name,
            'guestName' => $guest?->nickname,
            'pinForFriends' => $guest?->tableSession->pin,
            'isTableOpen' => $table->openSession()->exists(),
            'isInside' => $isInside,
            'isClosed' => $guest?->tableSession->status === SessionStatusEnum::Closed,
            'isPaid' => (int) $guest?->tableSession->paid_cents > 0,
            'due' => Money::format($dueCents),
            'hasDue' => $dueCents > 0,
            'rows' => $rows,
            'canClaim' => in_array(true, array_column($rows, 'canClaim'), true),
            'address' => $address,
            'addressQr' => $isInside ? $qrCodeService->svg($address) : '',
        ]);
    }
}
