<?php

declare(strict_types=1);

return [
    'guest_cookie' => 'seatpay_guest',
    'guest_cookie_minutes' => 60 * 12,

    // Em produção, o provedor simulado só sobe com isto ligado.
    'demo' => (bool) env('SEATPAY_DEMO', false),

    // O banco guarda em UTC; a fita e o CSV mostram a hora da casa.
    'timezone' => env('SEATPAY_TIMEZONE', 'America/Sao_Paulo'),

    'max_units_per_line' => 20,
    'max_units_per_order' => 50,

    'login_attempts_per_minute' => 5,
    'max_failed_pins' => 8,
    'failed_pins_per_minute' => 5,
    'late_after_minutes' => 12,

    'payment' => [
        'provider' => env('SEATPAY_PAYMENT_PROVIDER', 'fake'),
        'fake_mode' => env('SEATPAY_FAKE_MODE'),
        'pix_expires_in_minutes' => 10,
        'lost_charge_after_seconds' => 60,
        'webhook_tolerance_seconds' => 300,
    ],
];
