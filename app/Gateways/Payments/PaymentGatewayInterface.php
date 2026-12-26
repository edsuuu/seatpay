<?php

declare(strict_types=1);

namespace App\Gateways\Payments;

use Carbon\CarbonImmutable;

/**
 * A fronteira com o provedor de Pix. Criar a cobrança e estornar são idempotentes pela referência: repetir devolve
 * a mesma cobrança e o mesmo estorno. Provedor fora do ar é exceção, nunca nulo.
 */
interface PaymentGatewayInterface
{
    public function name(): string;

    public function createPixCharge(string $reference, int $amountCents, CarbonImmutable $expiresAt): ChargeData;

    public function findCharge(string $chargeId): ?ChargeData;

    public function findChargeByReference(string $reference): ?ChargeData;

    /**
     * Devolve como a cobrança ficou: cancelada ou, se o cliente pagou antes, aprovada.
     */
    public function cancelCharge(string $chargeId): ChargeData;

    public function refundCharge(string $reference): ChargeData;

    /**
     * @throws InvalidWebhookException
     */
    public function parseWebhook(string $body, string $signature): WebhookEventData;
}
