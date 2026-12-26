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
use RuntimeException;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaymentGatewayInterface::class, function (Application $app): PaymentGatewayInterface {
            $this->refuseFakeInProduction();

            return match (config('seatpay.payment.provider')) {
                'fake' => $app->make(FakeGateway::class),
                default => throw new InvalidArgumentException('unknown payment provider; set SEATPAY_PAYMENT_PROVIDER'),
            };
        });
    }

    /**
     * O Livewire repete estes middlewares em cada ação da tela, com a rota da página de origem. No terminal a
     * recusa espera o primeiro uso do provedor: sem .env o Laravel se acha em produção, e a instalação precisa rodar.
     */
    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            $this->refuseFakeInProduction();
        }

        Livewire::addPersistentMiddleware([EnsureStaffRole::class, EnsureGuestAtTable::class]);
    }

    /**
     * @throws RuntimeException
     */
    private function refuseFakeInProduction(): void
    {
        if ($this->app->isProduction() && config('seatpay.payment.provider') === 'fake' && config('seatpay.demo') !== true) {
            throw new RuntimeException('simulated provider in production; configure a real provider or set SEATPAY_DEMO=true');
        }
    }
}
