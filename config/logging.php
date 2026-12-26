<?php

declare(strict_types=1);

return [
    'default' => env('LOG_CHANNEL', 'seatpay'),

    'channels' => [
        'seatpay' => [
            'driver' => 'daily',
            'path' => storage_path('logs/seatpay.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'days' => 30,
            'replace_placeholders' => true,
        ],
    ],
];
