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

    /**
     * Só para o estorno da aprovação tardia, que não mexe em item: trava a comanda aberta ou fechada e nunca a
     * fecha nem reabre.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     * @return TResult
     *
     * @throws Throwable
     */
    public function runEvenIfClosed(int $sessionId, Closure $work): mixed
    {
        return DB::transaction(function () use ($sessionId, $work): mixed {
            TableSession::query()->whereKey($sessionId)->increment('bill_version');

            return $work();
        });
    }

    /**
     * O BillService é buscado aqui, e não no construtor, porque ele também usa esta trava.
     */
    private function closeIfSettled(TableSession $session): void
    {
        if ($session->status !== SessionStatusEnum::Open) {
            return;
        }

        $summary = app(BillService::class)->summary($session);
        if ($summary->isSettled()) {
            $session->close($summary);
        }
    }
}
