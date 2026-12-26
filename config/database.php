<?php

declare(strict_types=1);

$server = fn (string $driver, string $port, string $charset): array => [
    'driver' => $driver,
    'url' => env('DB_URL'),
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => env('DB_PORT', $port),
    'database' => env('DB_DATABASE', 'seatpay'),
    'username' => env('DB_USERNAME', 'seatpay'),
    'password' => env('DB_PASSWORD', ''),
    'charset' => $charset,
    'prefix' => '',
    'prefix_indexes' => true,
];

return [
    'default' => env('DB_CONNECTION', 'sqlite'),

    'connections' => [
        // WAL, espera e BEGIN IMMEDIATE: sem isso, quem lê e depois escreve na mesma transação recebe
        // "database is locked" quando outro processo escreve no meio.
        'sqlite' => [
            'driver' => 'sqlite',
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => (int) env('DB_BUSY_TIMEOUT', 5000),
            'journal_mode' => 'WAL',
            'synchronous' => 'NORMAL',
            'transaction_mode' => 'IMMEDIATE',
        ],

        'pgsql' => [
            ...$server('pgsql', '5432', 'utf8'),
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
        ],

        'mysql' => [
            ...$server('mysql', '3306', 'utf8mb4'),
            'collation' => 'utf8mb4_unicode_ci',
            'strict' => true,
            'engine' => 'InnoDB',
            // O padrão do MySQL tranca também os intervalos entre as linhas, e fechar o dia seguraria quem abre mesa.
            // Este é o nível padrão do PostgreSQL: a mesma regra vale nos dois.
            'isolation_level' => 'READ COMMITTED',
        ],
    ],
];
