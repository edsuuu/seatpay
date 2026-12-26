<?php

declare(strict_types=1);

namespace App\Services\Tables;

use App\Domain\BusinessRuleException;
use App\Domain\SessionStatusEnum;
use App\Domain\TablePin;
use App\Models\DiningTable;
use App\Models\Guest;
use App\Models\TableSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Random\RandomException;
use Throwable;

final readonly class TableSessionService
{
    public function __construct(private SessionLock $sessionLock) {}

    /**
     * Dois garçons ao mesmo tempo: quem decide é a coluna única open_table_id.
     *
     * @throws BusinessRuleException
     * @throws RandomException
     */
    public function open(int $tableId, User $openedBy): TableSession
    {
        $table = DiningTable::query()->where('is_active', true)->findOrFail($tableId);

        try {
            return TableSession::query()->create([
                'dining_table_id' => $table->id,
                'open_table_id' => $table->id,
                'status' => SessionStatusEnum::Open,
                'pin' => TablePin::generate(),
                'opened_by' => $openedBy->id,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw new BusinessRuleException("{$table->name} já está aberta.", previous: $exception);
        }
    }

    /**
     * Devolve o segredo do aparelho, que só existe aqui e no cookie: o banco guarda o SHA-256.
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function join(DiningTable $table, string $pin, string $nickname): string
    {
        $session = $table->openSession()->first();
        if (is_null($session)) {
            throw new BusinessRuleException('A mesa ainda não foi aberta. Chame o garçom.');
        }
        if (! TablePin::matches($session->pin, $pin)) {
            $session->increment('failed_pin_attempts');

            throw new BusinessRuleException('Código errado. Confira com o garçom.');
        }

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
