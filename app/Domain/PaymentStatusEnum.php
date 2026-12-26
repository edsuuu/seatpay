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

    /**
     * Encerrados sem dinheiro recebido: já soltaram o que cobriam.
     *
     * @return array<int, self>
     */
    public static function unpaid(): array
    {
        return [self::Declined, self::Expired, self::Canceled];
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'esperando o Pix',
            self::Approved => 'pago',
            self::Refunding => 'em estorno',
            self::Declined => 'recusado',
            self::Expired => 'vencido',
            self::Canceled => 'cancelado',
            self::Refunded => 'devolvido',
        };
    }

    /**
     * Vivo segura as unidades e as partes que reivindicou.
     */
    public function isLive(): bool
    {
        return in_array($this, [self::Pending, self::Approved, self::Refunding], true);
    }
}
