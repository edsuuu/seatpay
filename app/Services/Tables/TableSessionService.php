<?php

declare(strict_types=1);

namespace App\Services\Tables;

use App\Domain\BusinessRuleException;
use App\Domain\Money;
use App\Domain\SessionStatusEnum;
use App\Domain\TablePin;
use App\Models\DiningTable;
use App\Models\Guest;
use App\Models\TableSession;
use App\Models\User;
use App\Services\Bill\BillService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Random\RandomException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

final readonly class TableSessionService
{
    public function __construct(
        private SessionLock $sessionLock,
        private BillService $billService,
    ) {}

    /**
     * Dois garçons ao mesmo tempo: quem decide é a coluna única open_table_id. No MySQL, a mesa que acabou de
     * vagar pode pôr os dois em deadlock; o que cai tenta de novo e encontra a mesa aberta.
     *
     * @throws BusinessRuleException
     * @throws RandomException
     */
    public function open(int $tableId, User $openedBy): TableSession
    {
        $table = DiningTable::query()->where('is_active', true)->findOrFail($tableId);

        try {
            return DB::transaction(fn (): TableSession => TableSession::query()->create([
                'dining_table_id' => $table->id,
                'open_table_id' => $table->id,
                'status' => SessionStatusEnum::Open,
                'pin' => TablePin::generate(),
                'opened_by' => $openedBy->id,
            ]), attempts: 5);
        } catch (UniqueConstraintViolationException $exception) {
            throw new BusinessRuleException("{$table->name} já está aberta.", previous: $exception);
        }
    }

    /**
     * Fecha à mão a comanda sem saldo: vazia ou com tudo cancelado. Com algo pago, ela se fecha sozinha.
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function close(int $sessionId, User $closedBy): void
    {
        $this->sessionLock->run($sessionId, function (TableSession $session) use ($closedBy): void {
            $summary = $this->billService->summary($session);
            if ($summary->inProgressCents > 0) {
                throw new BusinessRuleException('Há pagamento ou estorno em andamento nesta comanda.');
            }
            if ($summary->dueCents > 0) {
                throw new BusinessRuleException('Ainda falta pagar '.Money::format($summary->dueCents).'.');
            }

            $session->close($summary, $closedBy->id);
        });
    }

    /**
     * Código novo, sempre diferente do anterior, que também desfaz o bloqueio por erros.
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function renewPin(int $sessionId): string
    {
        return $this->sessionLock->run($sessionId, $this->changePin(...));
    }

    /**
     * @throws RandomException
     */
    private function changePin(TableSession $session): string
    {
        do {
            $pin = TablePin::generate();
        } while ($pin === $session->pin);
        $session->update(['pin' => $pin, 'failed_pin_attempts' => 0]);

        return $pin;
    }

    /**
     * O aparelho removido não vê, não pede e não paga mais, e o código da mesa muda na mesma trava, para ele não
     * voltar com o que viu. Os itens dele continuam na conta.
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function removeGuest(int $sessionId, int $guestId): void
    {
        $this->sessionLock->run($sessionId, function (TableSession $session) use ($guestId): void {
            $revoked = $session->guests()->whereKey($guestId)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            if ($revoked > 0) {
                $this->changePin($session);
            }
        });
    }

    /**
     * Devolve o segredo do aparelho, que só existe aqui e no cookie: o banco guarda o SHA-256. Só o erro conta
     * para o limite por minuto, porque a mesa inteira sai pelo mesmo endereço do Wi-Fi da casa.
     *
     * @throws BusinessRuleException
     * @throws TooManyRequestsHttpException
     * @throws Throwable
     */
    public function join(DiningTable $table, string $pin, string $nickname): string
    {
        $session = $table->openSession()->first();
        if (is_null($session)) {
            throw new BusinessRuleException('A mesa ainda não foi aberta. Chame o garçom.');
        }

        $limiterKey = "failed-pin:{$session->id}:".request()->ip();
        if (RateLimiter::tooManyAttempts($limiterKey, (int) config('seatpay.failed_pins_per_minute'))) {
            throw new TooManyRequestsHttpException(RateLimiter::availableIn($limiterKey), 'Muitos códigos errados. Espere um minuto e tente de novo.');
        }
        $this->ensurePin($session, $pin, $limiterKey);

        $nickname = mb_trim((string) preg_replace('/[\s\p{C}]+/u', ' ', $nickname));
        if ($nickname === '' || mb_strlen($nickname) > 20) {
            throw new BusinessRuleException('Escreva um apelido de até 20 letras.');
        }

        $secret = Str::random(64);
        try {
            $this->sessionLock->run($session->id, function (TableSession $session) use ($nickname, $secret): void {
                foreach ($session->guests()->pluck('nickname') as $taken) {
                    if (mb_strtolower($taken) === mb_strtolower($nickname)) {
                        throw new BusinessRuleException('Já tem alguém com esse apelido nesta mesa.');
                    }
                }

                $session->guests()->create(['nickname' => $nickname, 'token_hash' => hash('sha256', $secret)]);
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw new BusinessRuleException('Já tem alguém com esse apelido nesta mesa.', previous: $exception);
        }

        return $secret;
    }

    /**
     * Confere e conta na mesma trava: palpites simultâneos não passam do limite de erros seguidos. O resultado
     * sai por retorno, e não por exceção, para a contagem do erro ser gravada.
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    private function ensurePin(TableSession $session, string $pin, string $limiterKey): void
    {
        $refusal = $this->sessionLock->run($session->id, function (TableSession $session) use ($pin): ?string {
            if ($session->failed_pin_attempts >= (int) config('seatpay.max_failed_pins')) {
                return 'Foram muitos códigos errados e a entrada foi bloqueada. Peça outro código ao garçom.';
            }
            if (! TablePin::matches($session->pin, $pin)) {
                $session->increment('failed_pin_attempts');

                return 'Código errado. Confira com o garçom.';
            }
            if ($session->failed_pin_attempts > 0) {
                $session->update(['failed_pin_attempts' => 0]);
            }

            return null;
        });
        if (is_null($refusal)) {
            return;
        }

        RateLimiter::hit($limiterKey);

        throw new BusinessRuleException($refusal);
    }

    public function tableAt(string $qrToken): DiningTable
    {
        return DiningTable::query()->where('qr_token', $qrToken)->where('is_active', true)->firstOrFail();
    }

    /**
     * O aparelho deste segredo, só se ele é desta mesa e a comanda dele ainda é a última dela.
     *
     * @param  mixed  $secret  o cookie como veio do navegador, que pode nem ser texto
     */
    public function guestAt(DiningTable $table, mixed $secret): ?Guest
    {
        if (! is_string($secret)) {
            return null;
        }

        $guest = Guest::query()
            ->with('tableSession')
            ->where('token_hash', hash('sha256', $secret))
            ->whereNull('revoked_at')
            ->first();
        if (is_null($guest) || $guest->tableSession->dining_table_id !== $table->id) {
            return null;
        }

        $latestSessionId = TableSession::query()->where('dining_table_id', $table->id)->max('id');

        return $guest->table_session_id === $latestSessionId ? $guest : null;
    }

    /**
     * @return Collection<int, DiningTable>
     */
    public function tables(): Collection
    {
        return DiningTable::query()->where('is_active', true)->with('openSession.guests')->orderBy('id')->get();
    }
}
