<?php

declare(strict_types=1);

namespace App\Services\Queries;

use App\Domain\SessionStatusEnum;
use App\Models\DayClosing;
use App\Models\Payment;
use App\Models\TableSession;
use Illuminate\Database\Eloquent\Collection;

/**
 * Só leitura, para o caixa e os relatórios. Regra de dinheiro mora nos serviços.
 */
final readonly class CashierQuery
{
    /**
     * @return Collection<int, TableSession>
     */
    public function openSessions(): Collection
    {
        return TableSession::query()
            ->with(['diningTable', 'guests' => fn ($guests) => $guests->whereNull('revoked_at')->orderBy('id')])
            ->where('status', SessionStatusEnum::Open)
            ->orderBy('id')
            ->get();
    }

    /**
     * Todos os pagamentos da comanda, do mais novo para o mais antigo, inclusive os que não deram certo.
     *
     * @return Collection<int, Payment>
     */
    public function payments(TableSession $session): Collection
    {
        return Payment::query()
            ->with('guest', 'user')
            ->where('table_session_id', $session->id)
            ->latest('id')
            ->get();
    }

    /**
     * Comandas fechadas que o próximo fechamento do dia leva.
     */
    public function waitingClosing(): int
    {
        return TableSession::query()->where('status', SessionStatusEnum::Closed)->whereNull('day_closing_id')->count();
    }

    /**
     * @return Collection<int, DayClosing>
     */
    public function closings(int $limit): Collection
    {
        return DayClosing::query()->with('user')->latest('id')->limit($limit)->get();
    }
}
