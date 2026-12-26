<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureGuestAtTable;
use App\Http\Middleware\EnsureStaffRole;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [
            __DIR__.'/../routes/web.php',
            __DIR__.'/../routes/table.php',
            __DIR__.'/../routes/station.php',
            __DIR__.'/../routes/floor.php',
            __DIR__.'/../routes/cashier.php',
            __DIR__.'/../routes/manage.php',
        ],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: fn () => Route::group([], base_path('routes/payments.php')),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->alias([
            'role' => EnsureStaffRole::class,
            'guest.table' => EnsureGuestAtTable::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {})
    ->create();
