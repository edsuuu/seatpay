<?php

declare(strict_types=1);

namespace App\Domain;

enum PaymentStatusEnum: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Refunding = 'refunding';
    case Declined = 'declined';
    case Expired = 'expired';
    case Canceled = 'canceled';
    case Refunded = 'refunded';

    /**
     * As situações de onde se chega a esta.
     *
     * @return array<int, self>
     */
    public function sources(): array
    {
        return match ($this) {
            self::Pending => [],
            self::Approved, self::Declined, self::Expired, self::Canceled => [self::Pending],
            self::Refunding => [self::Approved],
            self::Refunded => [self::Approved, self::Refunding],
        };
    }
}
