<?php

declare(strict_types=1);

namespace App\Domain;

enum SessionStatusEnum: string
{
    case Open = 'open';
    case Closed = 'closed';
}
