<?php

declare(strict_types=1);

return [
    'guest_cookie' => 'seatpay_guest',
    'guest_cookie_minutes' => 60 * 12,

    'max_units_per_line' => 20,
    'max_units_per_order' => 50,

    'login_attempts_per_minute' => 5,
    'late_after_minutes' => 12,

    'payment' => [
        'provider' => env('SEATPAY_PAYMENT_PROVIDER', 'fake'),
        'pix_expires_in_minutes' => 10,
        'webhook_tolerance_seconds' => 300,
    ],
];
