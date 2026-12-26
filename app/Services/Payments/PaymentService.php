<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Domain\BusinessRuleException;
use App\Domain\PaymentMethodEnum;
use App\Domain\PaymentStatusEnum;
use App\Gateways\Payments\PaymentGatewayInterface;
use App\Gateways\Payments\WebhookEventData;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\TableSession;
use App\Services\Bill\BillService;
use App\Services\Tables\SessionLock;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final readonly class PaymentService
{
    public function __construct(
        private SessionLock $sessionLock,
        private BillService $billService,
        private PaymentGatewayInterface $gateway,
    ) {}

    /**
     * Paga tudo o que ninguém pagou. O valor que a tela mostrou só serve para avisar que a conta mudou.
     *
     * @throws BusinessRuleException
     * @throws Throwable
     */
    public function startTable(Guest $guest, string $clientToken, int $seenCents): Payment
    {
        $payment = $this->sessionLock->run(
            $guest->table_session_id,
            fn (TableSession $session): Payment => $this->claimTable($session, $guest, $clientToken, $seenCents),
        );

        return $this->ensureCharge($payment);
    }

    /**
     * Lê a cobrança no provedor e aplica. O aviso, a tela que consulta e a conciliação passam por aqui, então a
     * ordem em que chegam não importa.
     *
     * @throws Throwable
     */
    public function sync(Payment $payment): Payment
    {
        if ($payment->refresh()->status !== PaymentStatusEnum::Pending) {
            return $payment;
        }

        $payment = $this->ensureCharge($payment);
        $charge = $this->gateway->findCharge((string) $payment->provider_charge_id);
        if (is_null($charge) || $charge->amountCents !== $payment->amount_cents) {
            throw new RuntimeException('provider charge does not match the payment');
        }
        if ($charge->status !== PaymentStatusEnum::Approved) {
            return $payment;
        }

        try {
            $this->sessionLock->run($payment->table_session_id, fn (): int => Payment::query()
                ->whereKey($payment->id)
                ->whereIn('status', PaymentStatusEnum::Approved->sources())
                ->update(['status' => PaymentStatusEnum::Approved]));
        } catch (BusinessRuleException $exception) {
            // Outro processo aplicou a mesma aprovação e a comanda fechou enquanto este esperava a trava.
            if ($payment->refresh()->status === PaymentStatusEnum::Pending) {
                throw $exception;
            }
            Log::channel('seatpay')->info('[INFO] payment already applied by another process', ['payment_id' => $payment->id]);
        }

        return $payment->refresh();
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

        $this->sync(Payment::query()->where('provider_charge_id', $event->charge_id)->firstOrFail());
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
     * A reivindicação é condicional mesmo dentro da trava: segunda barreira para quem um dia esquecer dela.
     *
     * @throws BusinessRuleException
     */
    private function claimTable(TableSession $session, Guest $guest, string $clientToken, int $seenCents): Payment
    {
        $requestHash = hash('sha256', "table|{$guest->id}|{$seenCents}");
        $existingPayment = Payment::query()->where('client_token', $clientToken)->first();
        if (! is_null($existingPayment)) {
            if (! hash_equals($existingPayment->request_hash, $requestHash)) {
                throw new BusinessRuleException('Aquele pagamento já foi iniciado. Confira a conta e tente de novo.');
            }

            return $existingPayment;
        }

        if (! is_null($guest->refresh()->revoked_at)) {
            throw new BusinessRuleException('Este aparelho saiu da comanda. Chame o garçom.');
        }

        $items = $this->billService->freeItems($session)->get();
        $amountCents = (int) $items->sum('price_cents');
        if ($amountCents === 0) {
            throw new BusinessRuleException('Não há nada em aberto para pagar.');
        }
        if ($amountCents !== $seenCents) {
            throw new BusinessRuleException('A conta mudou. Confira o valor novo e tente de novo.');
        }

        $payment = Payment::query()->create([
            'table_session_id' => $session->id,
            'guest_id' => $guest->id,
            'method' => PaymentMethodEnum::Pix,
            'amount_cents' => $amountCents,
            'status' => PaymentStatusEnum::Pending,
            'client_token' => $clientToken,
            'request_hash' => $requestHash,
            'reference' => 'seatpay-'.Str::lower((string) Str::ulid()),
            'expires_at' => now()->addMinutes((int) config('seatpay.payment.pix_expires_in_minutes')),
        ]);
        $claimed = $this->billService->freeItems($session)->whereKey($items->modelKeys())->update(['payment_id' => $payment->id]);
        if ($claimed !== $items->count()) {
            throw new BusinessRuleException('A conta mudou. Confira o valor novo e tente de novo.');
        }

        return $payment;
    }

    /**
     * Fora da trava, porque é rede. Repetir é seguro: a referência devolve a mesma cobrança.
     */
    private function ensureCharge(Payment $payment): Payment
    {
        if (! is_null($payment->provider_charge_id) || is_null($payment->expires_at)) {
            return $payment;
        }

        $charge = $this->gateway->createPixCharge($payment->reference, $payment->amount_cents, $payment->expires_at);
        $payment->update(['provider_charge_id' => $charge->id, 'pix_code' => $charge->pixCode]);

        return $payment;
    }
}
