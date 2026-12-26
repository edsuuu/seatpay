<?php

declare(strict_types=1);

namespace App\Gateways\Payments;

use RuntimeException;

final class InvalidWebhookException extends RuntimeException {}
