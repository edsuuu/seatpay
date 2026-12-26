<?php

declare(strict_types=1);

namespace App\Gateways\Payments;

use Carbon\CarbonImmutable;

/**
 * A fronteira com o provedor de Pix. Criar a cobrança é idempotente pela referência: repetir devolve a mesma.
 */
interface PaymentGatewayInterface
{
    public function name(): string;

    public function createPixCharge(string $reference, int $amountCents, CarbonImmutable $expiresAt): ChargeData;

    public function findCharge(string $chargeId): ?ChargeData;

    /**
     * @throws InvalidWebhookException
     */
    public function parseWebhook(string $body, string $signature): WebhookEventData;
}
