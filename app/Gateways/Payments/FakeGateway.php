<?php

declare(strict_types=1);

namespace App\Gateways\Payments;

use App\Domain\PaymentStatusEnum;
use App\Models\FakeCharge;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;

/**
 * Provedor simulado: guarda as cobranças dele em fake_charges e nada é cobrado de verdade.
 */
final class FakeGateway implements PaymentGatewayInterface
{
    public function name(): string
    {
        return 'fake';
    }

    public function createPixCharge(string $reference, int $amountCents, CarbonImmutable $expiresAt): ChargeData
    {
        $this->failWhen(FakeModeEnum::Down);
        $charge = FakeCharge::query()->firstOrCreate(['reference' => $reference], [
            'id' => Str::random(32),
            'amount_cents' => $amountCents,
            'status' => PaymentStatusEnum::Pending,
            'expires_at' => $expiresAt,
        ]);
        $this->failWhen(FakeModeEnum::DropResponse);

        return $this->toChargeData($charge);
    }

    public function findCharge(string $chargeId): ?ChargeData
    {
        $this->failWhen(FakeModeEnum::Down);
        $charge = FakeCharge::query()->find($chargeId);

        return is_null($charge) ? null : $this->toChargeData($charge);
    }

    public function findChargeByReference(string $reference): ?ChargeData
    {
        $this->failWhen(FakeModeEnum::Down);
        $charge = FakeCharge::query()->where('reference', $reference)->first();

        return is_null($charge) ? null : $this->toChargeData($charge);
    }

    public function cancelCharge(string $chargeId): ChargeData
    {
        $this->failWhen(FakeModeEnum::Down);
        FakeCharge::query()->whereKey($chargeId)->where('status', PaymentStatusEnum::Pending)->update(['status' => PaymentStatusEnum::Canceled]);

        return $this->toChargeData(FakeCharge::query()->findOrFail($chargeId));
    }

    public function refundCharge(string $reference): ChargeData
    {
        $this->failWhen(FakeModeEnum::Down, FakeModeEnum::RefundDown);
        FakeCharge::query()->where('reference', $reference)->where('status', PaymentStatusEnum::Approved)->update(['status' => PaymentStatusEnum::Refunded]);

        return $this->toChargeData(FakeCharge::query()->where('reference', $reference)->firstOrFail());
    }

    /**
     * A assinatura vem como "t=<segundos>,v1=<HMAC-SHA256 de "t.corpo">".
     */
    public function parseWebhook(string $body, string $signature): WebhookEventData
    {
        if (preg_match('/^t=(\d{1,12}),v1=([0-9a-f]{64})$/D', $signature, $parts) !== 1) {
            throw new InvalidWebhookException('malformed signature');
        }
        if (! hash_equals($this->sign($parts[1], $body), $parts[2])) {
            throw new InvalidWebhookException('signature mismatch');
        }
        if (abs(now()->getTimestamp() - (int) $parts[1]) > (int) config('seatpay.payment.webhook_tolerance_seconds')) {
            throw new InvalidWebhookException('signature expired');
        }

        try {
            $payload = json_decode($body, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidWebhookException('body is not JSON', previous: $exception);
        }
        if (! is_array($payload) || ! is_string($payload['event_id'] ?? null) || ! is_string($payload['charge_id'] ?? null)) {
            throw new InvalidWebhookException('event without identifiers');
        }

        return new WebhookEventData($payload['event_id'], $payload['charge_id']);
    }

    /**
     * O que o banco do cliente faria: aprova e avisa a casa.
     *
     * @throws JsonException
     */
    public function approve(string $chargeId): bool
    {
        $breaksContract = $this->mode() === FakeModeEnum::ApproveAfterCancel;
        $payable = FakeCharge::query()
            ->whereKey($chargeId)
            ->whereIn('status', $breaksContract ? [PaymentStatusEnum::Pending, PaymentStatusEnum::Canceled] : [PaymentStatusEnum::Pending])
            ->when(! $breaksContract, fn (Builder $query): Builder => $query->where('expires_at', '>', now()));

        return $this->decide($payable, $chargeId, PaymentStatusEnum::Approved);
    }

    /**
     * O banco do cliente recusou.
     *
     * @throws JsonException
     */
    public function decline(string $chargeId): bool
    {
        return $this->decide(FakeCharge::query()->whereKey($chargeId)->where('status', PaymentStatusEnum::Pending), $chargeId, PaymentStatusEnum::Declined);
    }

    /**
     * @throws JsonException
     */
    public function signedNotice(string $chargeId, string $eventId): Request
    {
        $timestamp = (string) now()->getTimestamp();
        $body = json_encode(['event_id' => $eventId, 'charge_id' => $chargeId], JSON_THROW_ON_ERROR);

        return Request::create(route('payments.webhook'), 'POST', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SIGNATURE' => "t={$timestamp},v1={$this->sign($timestamp, $body)}",
        ], content: $body);
    }

    /**
     * @param  Builder<FakeCharge>  $charge
     *
     * @throws JsonException
     */
    private function decide(Builder $charge, string $chargeId, PaymentStatusEnum $status): bool
    {
        if ($charge->update(['status' => $status]) === 0) {
            return false;
        }
        $this->deliver($this->signedNotice($chargeId, (string) Str::uuid()));

        return true;
    }

    private function mode(): ?FakeModeEnum
    {
        return FakeModeEnum::tryFrom((string) config('seatpay.payment.fake_mode'));
    }

    private function failWhen(FakeModeEnum ...$modes): void
    {
        if (in_array($this->mode(), $modes, true)) {
            throw new RuntimeException('simulated provider failure');
        }
    }

    /**
     * ponytail: entrega por dentro, pela rota de verdade, porque o servidor embutido do PHP pode ter um
     * processo só e travaria chamando a si mesmo. Um provedor real chama pela rede.
     */
    private function deliver(Request $notice): void
    {
        $currentRequest = request();

        try {
            app()->instance('request', $notice);
            Route::dispatch($notice);
        } finally {
            app()->instance('request', $currentRequest);
        }
    }

    private function sign(string $timestamp, string $body): string
    {
        $secret = hash_hmac('sha256', 'seatpay-fake-webhook', (string) config('app.key'));

        return hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
    }

    private function toChargeData(FakeCharge $charge): ChargeData
    {
        return new ChargeData(
            id: $charge->id,
            reference: $charge->reference,
            status: $charge->status,
            amountCents: $charge->amount_cents,
            pixCode: route('simulator.pix', $charge->id),
            expiresAt: $charge->expires_at,
        );
    }
}
