<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Domain\BusinessRuleException;
use App\Domain\PaymentMethodEnum;
use App\Domain\PaymentStatusEnum;
use App\Domain\PaymentTarget;
use App\Domain\PaymentTargetEnum;
use App\Gateways\Payments\ChargeData;
use App\Gateways\Payments\PaymentGatewayInterface;
use App\Gateways\Payments\WebhookEventData;
use App\Models\BillShare;
use App\Models\Guest;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\TableSession;
use App\Models\User;
use App\Services\Bill\BillService;
use App\Services\Tables\SessionLock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Rede sempre fora da trava, dinheiro sempre dentro dela. Quem encerra um pagamento solta o que ele cobria.
 */
final readonly class PaymentService
{
    public function __construct(
        private SessionLock $sessionLock,
        private BillService $billService,
        private PaymentGatewayInterface $gateway,
    ) {}

    /**
     * Paga tudo o que ninguém pagou, unidades e partes.
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function startTable(Guest $guest, string $clientToken, int $seenCents): Payment
    {
        return $this->start($guest, PaymentTarget::table(), $clientToken, $seenCents);
    }

    /**
     * Pix no celular. O valor que a tela mostrou só serve para avisar que a conta mudou.
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function start(Guest $guest, PaymentTarget $target, string $clientToken, int $seenCents): Payment
    {
        $payment = $this->claim($guest->table_session_id, $guest, $target, PaymentMethodEnum::Pix, $clientToken, $seenCents);
        if ($payment->status === PaymentStatusEnum::Pending && is_null($payment->provider_charge_id)) {
            $this->createCharge($payment);
        }

        return $payment;
    }

    /**
     * Dinheiro ou maquininha no caixa: o mesmo caminho, já aprovado.
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function receive(int $sessionId, User $cashier, PaymentTarget $target, PaymentMethodEnum $method, string $clientToken, int $seenCents): Payment
    {
        if ($method === PaymentMethodEnum::Pix) {
            throw new BusinessRuleException('No caixa, receba em dinheiro ou na maquininha.');
        }

        return $this->claim($sessionId, $cashier, $target, $method, $clientToken, $seenCents);
    }

    /**
     * Lê a cobrança no provedor e aplica. O aviso, a tela que consulta, o "conferir agora" do caixa e a
     * conciliação passam por aqui, então a ordem em que chegam não importa.
     *
     * @throws Throwable
     */
    public function sync(Payment $payment): Payment
    {
        $payment->refresh();
        if (in_array($payment->status, [PaymentStatusEnum::Approved, PaymentStatusEnum::Refunded], true)) {
            return $payment;
        }
        if ($payment->status === PaymentStatusEnum::Refunding) {
            return $this->finishRefund($payment);
        }

        $isPending = $payment->status === PaymentStatusEnum::Pending;
        $charge = $this->findCharge($payment);
        if (is_null($charge)) {
            if (! $isPending) {
                return $payment;
            }
            if ($payment->created_at?->diffInSeconds(now()) >= (int) config('seatpay.payment.lost_charge_after_seconds')) {
                return $this->settle($payment, PaymentStatusEnum::Canceled);
            }
            $charge = $this->createCharge($payment);
        }

        // Vencido aqui, primeiro cancela lá: só solta depois que o provedor confirma.
        if ($isPending && $charge->status === PaymentStatusEnum::Pending && $payment->expires_at?->isPast()) {
            $charge = $this->gateway->cancelCharge($charge->id);

            return $this->apply($payment, $charge, $charge->status === PaymentStatusEnum::Canceled ? PaymentStatusEnum::Expired : $charge->status);
        }

        return $this->apply($payment, $charge, $charge->status);
    }

    /**
     * Abrir a comanda chama isto: Pix vencido se resolve mesmo com o agendador parado.
     */
    public function syncOverdue(TableSession $session): void
    {
        $overdue = Payment::query()
            ->where('table_session_id', $session->id)
            ->where('status', PaymentStatusEnum::Pending)
            ->where('expires_at', '<', now())
            ->orderBy('id')
            ->limit(3)
            ->get();
        foreach ($overdue as $payment) {
            $this->syncOrLog($payment);
        }
    }

    /**
     * Relê os pendentes e repete os estornos em curso. Um que falha não atrapalha os outros.
     *
     * @return int quantos continuam em aberto
     */
    public function reconcile(): int
    {
        $remaining = 0;
        foreach (Payment::query()->whereIn('status', [PaymentStatusEnum::Pending, PaymentStatusEnum::Refunding])->lazyById() as $payment) {
            $this->syncOrLog($payment);
            if (in_array($payment->refresh()->status, [PaymentStatusEnum::Pending, PaymentStatusEnum::Refunding], true)) {
                $remaining++;
            }
        }

        return $remaining;
    }

    /**
     * Quem iniciou ou o caixa. Cancela no provedor e só solta depois da confirmação; se o Pix foi pago antes
     * disso, vale o pagamento.
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function cancel(Payment $payment, Guest|User $canceledBy): Payment
    {
        if ($canceledBy instanceof Guest && $payment->guest_id !== $canceledBy->id) {
            throw new BusinessRuleException('Só quem iniciou este pagamento, ou o caixa, pode cancelar.');
        }
        if ($payment->refresh()->status !== PaymentStatusEnum::Pending) {
            throw new BusinessRuleException('Este pagamento já terminou. Confira a conta.');
        }

        // Sem cobrança conhecida, cria e cancela a mesma referência: a criação que estiver a caminho já nasce morta.
        $charge = $this->findCharge($payment) ?? $this->createCharge($payment);
        $charge = $this->gateway->cancelCharge($charge->id);

        return $this->apply($payment, $charge, $charge->status, $canceledBy instanceof User ? ['canceled_by' => $canceledBy->id] : []);
    }

    /**
     * Duas etapas (decisão 17): grava "em estorno" na trava, devolve no provedor fora dela e só então solta os
     * itens. Dinheiro e maquininha não têm provedor: quem devolve é o caixa, e a trava é uma só.
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function refund(Payment $payment, User $refundedBy, string $reason): Payment
    {
        $reason = mb_trim($reason);
        if ($reason === '' || mb_strlen($reason) > 140) {
            throw new BusinessRuleException('Escreva o motivo, em até 140 letras.');
        }

        $hasProvider = $payment->method === PaymentMethodEnum::Pix;
        $this->sessionLock->run($payment->table_session_id, function () use ($payment, $refundedBy, $reason, $hasProvider): void {
            $refunding = Payment::query()
                ->whereKey($payment->id)
                ->where('status', PaymentStatusEnum::Approved)
                ->update([
                    'status' => $hasProvider ? PaymentStatusEnum::Refunding : PaymentStatusEnum::Refunded,
                    'refunded_by' => $refundedBy->id,
                    'refund_reason' => $reason,
                    'refunded_at' => $hasProvider ? null : now(),
                ]);
            if ($refunding === 0) {
                throw new BusinessRuleException('Este pagamento já está em estorno ou não foi aprovado.');
            }
            if (! $hasProvider) {
                $this->release($payment);
            }
        });
        Log::channel('seatpay')->info('[INFO] refund requested', ['payment_id' => $payment->id, 'user_id' => $refundedBy->id]);

        return $this->finishRefund($payment->refresh());
    }

    /**
     * O aviso só diz "olhe a cobrança X". Só fica processado depois de aplicado: se algo falhar antes, o
     * provedor recebe erro e manda de novo.
     *
     * @throws Throwable
     */
    public function handleWebhook(WebhookEventData $notice): void
    {
        $event = PaymentEvent::query()->firstOrCreate(
            ['provider' => $this->gateway->name(), 'event_key' => $notice->eventKey],
            ['charge_id' => $notice->chargeId],
        );
        if (! is_null($event->processed_at)) {
            return;
        }

        // Se a resposta da criação se perdeu, o pagamento ainda não conhece a cobrança: acha pela referência.
        $payment = Payment::query()->where('provider_charge_id', $event->charge_id)->first()
            ?? Payment::query()->where('reference', (string) $this->gateway->findCharge($event->charge_id)?->reference)->firstOrFail();
        $this->sync($payment);
        $event->update(['processed_at' => now()]);
    }

    public function pendingFor(Guest $guest): ?Payment
    {
        return Payment::query()
            ->where('guest_id', $guest->id)
            ->where('status', PaymentStatusEnum::Pending)
            ->latest('id')
            ->first();
    }

    /**
     * Token já usado devolve o pagamento que existe, mesmo que ele tenha fechado a comanda. A reivindicação é
     * condicional mesmo dentro da trava: segunda barreira para quem um dia esquecer dela.
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    private function claim(int $sessionId, Guest|User $payer, PaymentTarget $target, PaymentMethodEnum $method, string $clientToken, int $seenCents): Payment
    {
        $isGuest = $payer instanceof Guest;
        $requestHash = hash('sha256', implode('|', [$sessionId, $target->key(), $isGuest ? 'guest' : 'user', $payer->id, $method->value, $seenCents]));

        try {
            return $this->sessionLock->run($sessionId, function (TableSession $session) use ($payer, $isGuest, $target, $method, $clientToken, $seenCents, $requestHash): Payment {
                $existingPayment = $this->replay($clientToken, $requestHash);
                if (! is_null($existingPayment)) {
                    return $existingPayment;
                }
                if ($payer instanceof Guest) {
                    $payer->ensureInside();
                }

                $itemQuery = $this->itemsIn($session, $target);
                $shareQuery = $this->sharesIn($session, $target);
                $itemPrices = $itemQuery->clone()->pluck('price_cents', 'id');
                $shareAmounts = $shareQuery->clone()->pluck('amount_cents', 'id');
                $amountCents = (int) $itemPrices->sum() + (int) $shareAmounts->sum();
                if ($amountCents === 0) {
                    throw new BusinessRuleException('Não há nada em aberto para pagar.');
                }
                if ($amountCents !== $seenCents) {
                    throw new BusinessRuleException('A conta mudou. Confira o valor novo e tente de novo.');
                }

                $isPix = $method === PaymentMethodEnum::Pix;
                $payment = Payment::query()->create([
                    'table_session_id' => $session->id,
                    'guest_id' => $isGuest ? $payer->id : null,
                    'user_id' => $isGuest ? null : $payer->id,
                    'method' => $method,
                    'amount_cents' => $amountCents,
                    'status' => $isPix ? PaymentStatusEnum::Pending : PaymentStatusEnum::Approved,
                    'client_token' => $clientToken,
                    'request_hash' => $requestHash,
                    'reference' => 'seatpay-'.Str::lower((string) Str::ulid()),
                    'expires_at' => $isPix ? now()->addMinutes((int) config('seatpay.payment.pix_expires_in_minutes')) : null,
                ]);
                $claimed = $itemQuery->whereKey($itemPrices->keys())->update(['payment_id' => $payment->id])
                    + $shareQuery->whereKey($shareAmounts->keys())->update(['payment_id' => $payment->id]);
                if ($claimed !== $itemPrices->count() + $shareAmounts->count()) {
                    throw new BusinessRuleException('A conta mudou. Confira o valor novo e tente de novo.');
                }

                return $payment;
            });
        } catch (BusinessRuleException $exception) {
            return $this->replay($clientToken, $requestHash) ?? throw $exception;
        }
    }

    /**
     * @return Builder<OrderItem>
     */
    private function itemsIn(TableSession $session, PaymentTarget $target): Builder
    {
        $items = $this->billService->freeItems($session);

        return match ($target->type) {
            PaymentTargetEnum::Table => $items,
            PaymentTargetEnum::Stub => $items->where('guest_id', $target->id),
            PaymentTargetEnum::Share => $items->whereKey([]),
        };
    }

    /**
     * @return Builder<BillShare>
     */
    private function sharesIn(TableSession $session, PaymentTarget $target): Builder
    {
        $shares = $this->billService->openShares($session);

        return match ($target->type) {
            PaymentTargetEnum::Table => $shares,
            PaymentTargetEnum::Stub => $shares->whereKey([]),
            PaymentTargetEnum::Share => $shares->whereKey($target->id),
        };
    }

    /**
     * @throws BusinessRuleException
     */
    private function replay(string $clientToken, string $requestHash): ?Payment
    {
        $payment = Payment::query()->where('client_token', $clientToken)->first();
        if (! is_null($payment) && ! hash_equals($payment->request_hash, $requestHash)) {
            throw new BusinessRuleException('Aquele pagamento já foi iniciado. Confira a conta e tente de novo.');
        }

        return $payment;
    }

    /**
     * Repetir é seguro: a referência devolve a mesma cobrança.
     */
    private function createCharge(Payment $payment): ChargeData
    {
        $expiresAt = $payment->expires_at ?? throw new RuntimeException('payment without a provider');

        return $this->remember($payment, $this->gateway->createPixCharge($payment->reference, $payment->amount_cents, $expiresAt));
    }

    /**
     * Sem o identificador, a resposta da criação se perdeu: procura pela referência.
     */
    private function findCharge(Payment $payment): ?ChargeData
    {
        if (is_null($payment->provider_charge_id)) {
            $charge = $this->gateway->findChargeByReference($payment->reference);

            return is_null($charge) ? null : $this->remember($payment, $charge);
        }

        return $this->gateway->findCharge($payment->provider_charge_id) ?? throw new RuntimeException('provider lost the charge');
    }

    private function remember(Payment $payment, ChargeData $charge): ChargeData
    {
        $payment->update(['provider_charge_id' => $charge->id, 'pix_code' => $charge->pixCode]);

        return $charge;
    }

    /**
     * @param  array<string, mixed>  $details
     *
     * @throws Throwable
     */
    private function apply(Payment $payment, ChargeData $charge, PaymentStatusEnum $status, array $details = []): Payment
    {
        if ($charge->amountCents !== $payment->amount_cents) {
            throw new RuntimeException('provider charge does not match the payment');
        }

        return match ($status) {
            PaymentStatusEnum::Pending => $payment,
            PaymentStatusEnum::Approved => $this->approve($payment),
            PaymentStatusEnum::Declined, PaymentStatusEnum::Expired, PaymentStatusEnum::Canceled => $this->settle($payment, $status, $details),
            default => throw new RuntimeException('provider refunded a charge nobody asked to refund'),
        };
    }

    /**
     * Aprovação que chega para pagamento já encerrado não volta a cobrir nada: o dinheiro é devolvido, com a
     * comanda aberta ou fechada.
     *
     * @throws Throwable
     */
    private function approve(Payment $payment): Payment
    {
        $payment = $this->settle($payment, PaymentStatusEnum::Approved);
        if (! in_array($payment->status, PaymentStatusEnum::unpaid(), true)) {
            return $payment;
        }

        $this->sessionLock->runEvenIfClosed($payment->table_session_id, fn (): int => Payment::query()
            ->whereKey($payment->id)
            ->whereIn('status', PaymentStatusEnum::unpaid())
            ->update([
                'status' => PaymentStatusEnum::Refunding,
                'late_approved_at' => now(),
                'refund_reason' => 'Aprovado depois de encerrado',
            ]));
        Log::channel('seatpay')->warning('[WARN] late approval, refunding', ['payment_id' => $payment->id]);

        return $this->finishRefund($payment->refresh());
    }

    /**
     * Muda a situação uma vez só, a partir de onde a mudança é permitida. Zero linhas quer dizer que outro
     * processo já resolveu, e vale o que ele gravou.
     *
     * @param  array<string, mixed>  $details
     *
     * @throws Throwable
     */
    private function settle(Payment $payment, PaymentStatusEnum $status, array $details = []): Payment
    {
        if (! in_array($payment->status, $status->sources(), true)) {
            return $payment;
        }

        try {
            $this->sessionLock->run($payment->table_session_id, function () use ($payment, $status, $details): void {
                $changed = Payment::query()->whereKey($payment->id)->whereIn('status', $status->sources())->update(['status' => $status, ...$details]);
                if ($changed === 1 && ! $status->isLive()) {
                    $this->release($payment);
                }
            });
        } catch (BusinessRuleException $exception) {
            // Outro processo aplicou o mesmo estado e a comanda fechou enquanto este esperava a trava.
            if (in_array($payment->refresh()->status, $status->sources(), true)) {
                throw $exception;
            }
            Log::channel('seatpay')->info('[INFO] payment already settled by another process', ['payment_id' => $payment->id]);
        }

        return $payment->refresh();
    }

    /**
     * Fora da trava pede a devolução, que é idempotente pela referência. Falhou: continua em estorno e a
     * conciliação repete.
     *
     * @throws Throwable
     */
    private function finishRefund(Payment $payment): Payment
    {
        if ($payment->status !== PaymentStatusEnum::Refunding) {
            return $payment;
        }

        try {
            if ($this->gateway->refundCharge($payment->reference)->status !== PaymentStatusEnum::Refunded) {
                throw new RuntimeException('provider did not confirm the refund');
            }
        } catch (Throwable $exception) {
            Log::channel('seatpay')->warning('[WARN] refund not confirmed, will retry', ['payment_id' => $payment->id, 'exception' => $exception]);

            return $payment;
        }

        if (is_null($payment->late_approved_at)) {
            return $this->settle($payment, PaymentStatusEnum::Refunded, ['refunded_at' => now()]);
        }

        $this->sessionLock->runEvenIfClosed($payment->table_session_id, fn (): int => Payment::query()
            ->whereKey($payment->id)
            ->where('status', PaymentStatusEnum::Refunding)
            ->update(['status' => PaymentStatusEnum::Refunded, 'refunded_at' => now()]));

        return $payment->refresh();
    }

    /**
     * Devolve à conta o que o pagamento cobria. Sempre dentro da trava.
     */
    private function release(Payment $payment): void
    {
        OrderItem::query()->where('payment_id', $payment->id)->update(['payment_id' => null]);
        BillShare::query()->where('payment_id', $payment->id)->update(['payment_id' => null]);
    }

    private function syncOrLog(Payment $payment): void
    {
        try {
            $this->sync($payment);
        } catch (Throwable $exception) {
            Log::channel('seatpay')->warning('[WARN] payment not reconciled, will retry', ['payment_id' => $payment->id, 'exception' => $exception]);
        }
    }
}
