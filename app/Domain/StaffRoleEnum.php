<?php

declare(strict_types=1);

namespace App\Domain;

enum StaffRoleEnum: string
{
    case Manager = 'manager';
    case Waiter = 'waiter';
    case Cashier = 'cashier';
    case Station = 'station';

    public function label(): string
    {
        return match ($this) {
            self::Manager => 'Gerência',
            self::Waiter => 'Salão',
            self::Cashier => 'Caixa',
            self::Station => 'Cozinha ou bar',
        };
    }
}
