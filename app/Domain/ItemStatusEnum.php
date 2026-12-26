<?php

declare(strict_types=1);

namespace App\Domain;

enum ItemStatusEnum: string
{
    case Received = 'received';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Delivered = 'delivered';
    case Canceled = 'canceled';

    /**
     * As situações de onde se chega a esta.
     *
     * @return array<int, self>
     */
    public function sources(): array
    {
        return match ($this) {
            self::Received => [],
            self::Preparing => [self::Received],
            self::Ready => [self::Preparing],
            self::Delivered => [self::Ready],
            self::Canceled => [self::Received, self::Preparing, self::Ready, self::Delivered],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Received => 'recebido',
            self::Preparing => 'preparando',
            self::Ready => 'pronto',
            self::Delivered => 'entregue',
            self::Canceled => 'cancelado',
        };
    }
}
