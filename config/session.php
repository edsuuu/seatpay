<?php

declare(strict_types=1);

return [
    'driver' => env('SESSION_DRIVER', 'file'),
    'cookie' => 'seatpay_session',
    'secure' => env('SESSION_SECURE_COOKIE', env('APP_ENV') === 'production'),
];
