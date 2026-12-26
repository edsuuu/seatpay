<?php

declare(strict_types=1);

namespace App\Services\Bill;

use App\Domain\BillSummary;
use App\Domain\BusinessRuleException;
use App\Domain\EqualSplit;
use App\Domain\GuestMark;
use App\Domain\ItemStatusEnum;
use App\Models\BillShare;
use App\Models\BillSplit;
use App\Models\Guest;
use App\Models\OrderItem;
use App\Models\TableSession;
use App\Services\Tables\SessionLock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/**
 * A conta sai sempre das linhas: não existe coluna de saldo para sair de sincronia.
 */
final readonly class BillService
{
    public function __construct(private SessionLock $sessionLock) {}

    public function summary(TableSession $session): BillSummary
    {
        return $this->summaries([$session->id])[$session->id];
    }

    /**
     * ponytail: são três leituras, e fora da trava uma divisão pode nascer entre elas. A tela se corrige na consulta
     * seguinte e o valor a pagar é sempre refeito dentro da trava; se incomodar, leia numa transação REPEATABLE READ.
     *
     * @param  array<int, int>  $sessionIds
     * @return array<int, BillSummary>
     */
    public function summaries(array $sessionIds): array
    {
        $units = array_fill_keys($sessionIds, []);
        $items = OrderItem::query()
            ->with('payment')
            ->whereIn('table_session_id', $sessionIds)
            ->where('status', '!=', ItemStatusEnum::Canceled)
            ->whereNull('bill_split_id')
            ->get();
        foreach ($items as $item) {
            $units[$item->table_session_id][] = [
                'price_cents' => $item->price_cents,
                'payment_status' => $item->payment?->status,
                'guest_id' => $item->guest_id,
            ];
        }

        foreach (BillSplit::query()->with('shares.payment')->whereIn('table_session_id', $sessionIds)->get() as $split) {
            foreach ($split->shares as $share) {
                $units[$split->table_session_id][] = [
                    'price_cents' => $share->amount_cents,
                    'payment_status' => $share->payment?->status,
                    'is_share' => true,
                ];
            }
        }

        return array_map(BillSummary::fromUnits(...), $units);
    }

    /**
     * @return Collection<int, OrderItem>
     */
    public function items(TableSession $session): Collection
    {
        return $session->items()->with('payment')->orderBy('id')->get();
    }

    /**
     * As partes iguais da comanda, na ordem em que nasceram.
     *
     * @return Collection<int, BillShare>
     */
    public function shares(TableSession $session): Collection
    {
        return BillShare::query()
            ->with('payment')
            ->whereHas('billSplit', fn (Builder $query): Builder => $query->where('table_session_id', $session->id))
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Builder<BillShare>
     */
    public function openShares(TableSession $session): Builder
    {
        return BillShare::query()
            ->whereNull('payment_id')
            ->whereIn('bill_split_id', BillSplit::query()->where('table_session_id', $session->id)->select('id'));
    }

    /**
     * As unidades que ninguém pagou, está pagando nem dividiu.
     *
     * @return Builder<OrderItem>
     */
    public function freeItems(TableSession $session): Builder
    {
        return OrderItem::query()
            ->where('table_session_id', $session->id)
            ->where('status', '!=', ItemStatusEnum::Canceled)
            ->whereNull('payment_id')
            ->whereNull('bill_split_id');
    }

    /**
     * Passa uma unidade livre para quem tocou nela. Vale o primeiro toque: quem tocou vendo outro dono é avisado.
     *
     * @param  ?int  $seenGuestId  o dono que a tela mostrava; nulo é a unidade sem dono
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function claimItem(Guest $guest, int $itemId, ?int $seenGuestId): void
    {
        if ($seenGuestId === $guest->id) {
            return;
        }

        $this->sessionLock->run($guest->table_session_id, function (TableSession $session) use ($guest, $itemId, $seenGuestId): void {
            $guest->ensureInside();

            $claimed = $this->freeItems($session)->whereKey($itemId)->where('guest_id', $seenGuestId)->update(['guest_id' => $guest->id]);
            if ($claimed === 0) {
                throw new BusinessRuleException('Este item mudou agora há pouco. Confira a conta.');
            }
        });
    }

    /**
     * Uma foto das unidades livres deste momento, de todos os donos, repartida em partes iguais. O que for
     * pedido depois fica fora dela.
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function split(int $sessionId, int $parts): BillSplit
    {
        if ($parts < 2 || $parts > 20) {
            throw new BusinessRuleException('Dá para dividir de 2 a 20 pessoas.');
        }

        return $this->sessionLock->run($sessionId, function (TableSession $session) use ($parts): BillSplit {
            $items = $this->freeItems($session)->get();
            if ($items->isEmpty()) {
                throw new BusinessRuleException('Não há nada em aberto para dividir.');
            }

            $amountCents = (int) $items->sum('price_cents');
            $amounts = EqualSplit::parts($amountCents, $parts);
            $split = BillSplit::query()->create(['table_session_id' => $session->id, 'parts' => $parts, 'amount_cents' => $amountCents]);
            $covered = $this->freeItems($session)->whereKey($items->modelKeys())->update(['bill_split_id' => $split->id]);
            if ($covered !== $items->count()) {
                throw new BusinessRuleException('A conta mudou. Confira o valor novo e tente de novo.');
            }
            $split->shares()->createMany(array_map(fn (int $cents): array => ['amount_cents' => $cents], $amounts));

            return $split;
        });
    }

    /**
     * Só enquanto ninguém pegou parte nenhuma: as unidades voltam para o canhoto de quem pediu.
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function undoSplit(int $sessionId, int $splitId): void
    {
        $this->sessionLock->run($sessionId, function (TableSession $session) use ($splitId): void {
            $split = BillSplit::query()->whereKey($splitId)->where('table_session_id', $session->id)->first();
            if (is_null($split)) {
                throw new BusinessRuleException('Esta divisão já foi desfeita.');
            }
            if ($split->shares()->whereNotNull('payment_id')->exists()) {
                throw new BusinessRuleException('Alguém já pagou ou está pagando uma parte. Não dá mais para desfazer.');
            }

            $split->items()->update(['bill_split_id' => null]);
            $split->shares()->delete();
            $split->delete();
        });
    }

    /**
     * Tira da divisão uma unidade que vai ser cancelada: o preço dela sai das partes em aberto, que se repartem
     * de novo. Roda dentro da trava de quem cancela.
     *
     * @throws BusinessRuleException
     */
    public function removeFromSplit(OrderItem $item): void
    {
        $shares = BillShare::query()->where('bill_split_id', $item->bill_split_id)->whereNull('payment_id')->orderBy('id')->get();
        $remainingCents = (int) $shares->sum('amount_cents') - $item->price_cents;
        if ($remainingCents < 0) {
            throw new BusinessRuleException('As partes em aberto da divisão não cobrem este item. Estorne uma parte antes de cancelar.');
        }

        $amounts = $remainingCents === 0 ? [] : EqualSplit::parts($remainingCents, min($shares->count(), $remainingCents));
        foreach ($shares->values() as $index => $share) {
            if (isset($amounts[$index])) {
                $share->update(['amount_cents' => $amounts[$index]]);
            } else {
                $share->delete();
            }
        }

        $split = BillSplit::query()->findOrFail($item->bill_split_id);
        $item->update(['bill_split_id' => null]);
        if ($split->items()->doesntExist()) {
            $split->delete();
        }
    }

    /**
     * @return array<int, string>
     */
    public function marks(TableSession $session): array
    {
        return GuestMark::all($session->guests()->get()->mapWithKeys(fn (Guest $guest): array => [$guest->id => $guest->nickname])->all());
    }
}
