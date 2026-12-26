<?php

declare(strict_types=1);

namespace App\Domain;

enum PaymentMethodEnum: string
{
    case Pix = 'pix';
    case Cash = 'cash';
    case Card = 'card';

    public function label(): string
    {
        return match ($this) {
            self::Pix => 'Pix',
            self::Cash => 'Dinheiro',
            self::Card => 'Maquininha',
        };
    }
}
