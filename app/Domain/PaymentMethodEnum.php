<?php

declare(strict_types=1);

namespace App\Domain;

enum PaymentMethodEnum: string
{
    case Pix = 'pix';
    case Cash = 'cash';
    case Card = 'card';
}
