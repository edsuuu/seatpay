<?php

declare(strict_types=1);

namespace App\Services\Tables;

use App\Domain\BusinessRuleException;
use App\Domain\SessionStatusEnum;
use App\Models\TableSession;
use App\Services\Bill\BillService;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

final readonly class SessionLock
{
    public function __construct(private BillService $billService) {}

    /**
     * Única porta para mudar o dinheiro de uma comanda. O UPDATE é a primeira instrução da transação: no
     * PostgreSQL e no MySQL ele trava a linha até o commit, e no SQLite a transação é IMMEDIATE. Nada de
     * rede aqui dentro. No fim, comanda com a conta zerada fecha.
     *
     * @template TResult
     *
     * @param  Closure(TableSession): TResult  $work
     * @return TResult
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function run(int $sessionId, Closure $work): mixed
    {
        return DB::transaction(function () use ($sessionId, $work): mixed {
            $locked = TableSession::query()
                ->whereKey($sessionId)
                ->where('status', SessionStatusEnum::Open)
                ->increment('bill_version');
            if ($locked === 0) {
                throw new BusinessRuleException('A comanda fechou. Chame o garçom.');
            }

            $session = TableSession::query()->findOrFail($sessionId);
            $result = $work($session);
            $this->closeIfSettled($session);

            return $result;
        });
    }

    private function closeIfSettled(TableSession $session): void
    {
        $summary = $this->billService->summary($session);
        if (! $summary->isSettled()) {
            return;
        }

        $session->update([
            'status' => SessionStatusEnum::Closed,
            'open_table_id' => null,
            'closed_at' => now(),
            'total_cents' => $summary->totalCents,
            'paid_cents' => $summary->paidCents,
        ]);
    }
}
