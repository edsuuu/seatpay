<?php

declare(strict_types=1);

namespace App\Gateways\Payments;

final readonly class WebhookEventData
{
    public function __construct(
        public string $eventKey,
        public string $chargeId,
    ) {}
}
