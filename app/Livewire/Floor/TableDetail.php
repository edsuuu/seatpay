<?php

declare(strict_types=1);

namespace App\Livewire\Floor;

use App\Domain\Money;
use App\Livewire\Concerns\CancelsItems;
use App\Livewire\Concerns\GuardsActions;
use App\Livewire\Concerns\IdentifiesStaff;
use App\Models\DiningTable;
use App\Models\TableSession;
use App\Services\Bill\BillService;
use App\Services\Kitchen\KitchenService;
use App\Services\Payments\QrCodeService;
use App\Services\Tables\TableSessionService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * As ações levam a comanda que a tela mostrava: se a mesa já virou outra comanda, o serviço recusa.
 */
final class TableDetail extends Component
{
    use CancelsItems;
    use GuardsActions;
    use IdentifiesStaff;

    #[Locked]
    public int $tableId = 0;

    public function mount(string $tableId): void
    {
        $this->tableId = DiningTable::query()->where('is_active', true)->findOrFail((int) $tableId)->id;
    }

    public function open(TableSessionService $tableSessionService): void
    {
        $this->attempt(fn () => $tableSessionService->open($this->tableId, $this->staff()));
        $this->dispatch('focus-on', target: 'pin');
    }

    public function renewPin(int $sessionId, TableSessionService $tableSessionService): void
    {
        $this->attempt(fn () => $tableSessionService->renewPin($sessionId));
        $this->dispatch('focus-on', target: 'pin');
    }

    public function removeGuest(int $sessionId, int $guestId, TableSessionService $tableSessionService): void
    {
        $this->attempt(fn () => $tableSessionService->removeGuest($sessionId, $guestId));
        $this->dispatch('focus-on', target: 'people');
    }

    public function deliver(int $orderId, int $line, KitchenService $kitchenService): void
    {
        $this->attempt(fn (): bool => $kitchenService->deliver($orderId, $line));
        $this->dispatch('focus-on', target: 'items');
    }

    public function close(int $sessionId, TableSessionService $tableSessionService): void
    {
        if ($this->attempt(fn () => $tableSessionService->close($sessionId, $this->staff()))) {
            $this->redirectRoute('floor.tables');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionView(TableSession $session, BillService $billService): array
    {
        $summary = $billService->summary($session);

        return [
            'id' => $session->id,
            'pin' => $session->pin,
            'isEntryLocked' => $session->failed_pin_attempts >= (int) config('seatpay.max_failed_pins'),
            'people' => $session->guests()->whereNull('revoked_at')->orderBy('id')->pluck('nickname', 'id')->all(),
            'rows' => $this->itemRows($session, true, $billService),
            'total' => Money::format($summary->totalCents),
            'paid' => Money::format($summary->paidCents),
            'inProgress' => Money::format($summary->inProgressCents),
            'due' => Money::format($summary->dueCents),
            'canClose' => $summary->dueCents === 0 && $summary->inProgressCents === 0,
        ];
    }

    public function render(BillService $billService, QrCodeService $qrCodeService): View
    {
        $table = DiningTable::query()->with('openSession')->findOrFail($this->tableId);
        $address = route('table.show', $table->qr_token);

        return view('livewire.floor.table-detail', [
            'tableName' => $table->name,
            'address' => $address,
            'addressQr' => $qrCodeService->svg($address),
            'session' => is_null($table->openSession) ? null : $this->sessionView($table->openSession, $billService),
        ]);
    }
}
