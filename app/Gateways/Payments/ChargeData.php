<?php

declare(strict_types=1);

namespace App\Gateways\Payments;

use App\Domain\PaymentStatusEnum;
use Carbon\CarbonImmutable;

final readonly class ChargeData
{
    public function __construct(
        public string $id,
        public string $reference,
        public PaymentStatusEnum $status,
        public int $amountCents,
        public string $pixCode,
        public CarbonImmutable $expiresAt,
    ) {}
}
