<?php

declare(strict_types=1);

namespace App\Services\Closing;

use App\Domain\BusinessRuleException;
use App\Domain\ItemStatusEnum;
use App\Domain\PaymentMethodEnum;
use App\Domain\PaymentStatusEnum;
use App\Domain\SessionStatusEnum;
use App\Models\DayClosing;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\TableSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class DayClosingService
{
    /**
     * Marca primeiro, confere depois e soma só o que marcou (decisão 13). Nenhuma leitura vem antes da marcação:
     * a comanda que abre ou fecha depois dela fica para o fechamento seguinte.
     *
     * No MySQL, o REPEATABLE READ padrão tranca também os intervalos entre as comandas, e a marcação entrava em
     * deadlock com o salão. READ COMMITTED tranca só as linhas, que é o que o PostgreSQL já faz.
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function close(User $closedBy): DayClosing
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        }

        $closing = DB::transaction(function () use ($closedBy): DayClosing {
            $closing = DayClosing::query()->create(['user_id' => $closedBy->id]);
            $marked = TableSession::query()
                ->where('status', SessionStatusEnum::Closed)
                ->whereNull('day_closing_id')
                ->update(['day_closing_id' => $closing->id]);
            $blockers = $this->blockers();
            if (count($blockers) > 0) {
                throw new BusinessRuleException('Ainda não dá para fechar o dia. '.implode('; ', $blockers).'.');
            }
            if ($marked === 0) {
                throw new BusinessRuleException('Não há comanda esperando fechamento. Confira se outro caixa acabou de fechar o dia.');
            }

            $closing->update($this->totals($closing));

            return $closing;
        });
        Log::channel('seatpay')->info('[INFO] day closed', ['day_closing_id' => $closing->id, 'user_id' => $closedBy->id]);

        return $closing;
    }

    /**
     * O que impede o fechamento agora, uma frase por comanda ou pagamento.
     *
     * @return array<int, string>
     */
    public function blockers(): array
    {
        $blockers = [];
        foreach (TableSession::query()->with('diningTable')->where('status', SessionStatusEnum::Open)->orderBy('id')->get() as $session) {
            $blockers[] = "{$session->diningTable->name} está aberta";
        }

        $payments = Payment::query()
            ->with('tableSession.diningTable')
            ->whereIn('status', [PaymentStatusEnum::Pending, PaymentStatusEnum::Refunding])
            ->orderBy('id')
            ->get();
        foreach ($payments as $payment) {
            $situation = $payment->status === PaymentStatusEnum::Pending ? 'pagamento pendente' : 'estorno em curso';
            $blockers[] = "{$payment->tableSession->diningTable->name} tem {$situation}";
        }

        return $blockers;
    }

    /**
     * Uma linha por pagamento das comandas do fechamento, com quem pagou, quem recebeu e quem estornou: a base do CSV.
     *
     * @return Collection<int, Payment>
     */
    public function payments(DayClosing $closing): Collection
    {
        return Payment::query()
            ->with('tableSession.diningTable', 'guest', 'user', 'refundedBy')
            ->whereIn('table_session_id', $closing->tableSessions()->select('id'))
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array<string, int>
     */
    private function totals(DayClosing $closing): array
    {
        $payments = $this->payments($closing);
        $approved = $payments->where('status', PaymentStatusEnum::Approved);
        $items = OrderItem::query()->whereIn('table_session_id', $closing->tableSessions()->select('id'));

        return [
            'sessions_count' => $closing->tableSessions()->count(),
            'sold_items_count' => $items->clone()->where('status', '!=', ItemStatusEnum::Canceled)->count(),
            'canceled_items_count' => $items->clone()->where('status', ItemStatusEnum::Canceled)->count(),
            'total_cents' => (int) $closing->tableSessions()->sum('total_cents'),
            'pix_cents' => (int) $approved->where('method', PaymentMethodEnum::Pix)->sum('amount_cents'),
            'cash_cents' => (int) $approved->where('method', PaymentMethodEnum::Cash)->sum('amount_cents'),
            'card_cents' => (int) $approved->where('method', PaymentMethodEnum::Card)->sum('amount_cents'),
            'refunded_cents' => (int) $payments->where('status', PaymentStatusEnum::Refunded)->sum('amount_cents'),
        ];
    }
}
