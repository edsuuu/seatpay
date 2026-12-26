<?php

declare(strict_types=1);

namespace App\Providers;

use App\Gateways\Payments\FakeGateway;
use App\Gateways\Payments\PaymentGatewayInterface;
use App\Http\Middleware\EnsureGuestAtTable;
use App\Http\Middleware\EnsureStaffRole;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Livewire\Livewire;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaymentGatewayInterface::class, fn (Application $app): PaymentGatewayInterface => match (config('seatpay.payment.provider')) {
            'fake' => $app->make(FakeGateway::class),
            default => throw new InvalidArgumentException('unknown payment provider; set SEATPAY_PAYMENT_PROVIDER'),
        });
    }

    /**
     * O Livewire repete estes middlewares em cada ação da tela, com a rota da página de origem.
     */
    public function boot(): void
    {
        Livewire::addPersistentMiddleware([EnsureStaffRole::class, EnsureGuestAtTable::class]);
    }
}
