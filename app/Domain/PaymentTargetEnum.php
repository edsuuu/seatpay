<?php

declare(strict_types=1);

namespace App\Domain;

enum PaymentTargetEnum: string
{
    case Table = 'table';
    case Stub = 'stub';
    case Share = 'share';
}
