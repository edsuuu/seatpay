<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Payments\PaymentService;
use Illuminate\Console\Command;

final class Reconcile extends Command
{
    protected $signature = 'seatpay:reconcile';

    protected $description = 'Relê os Pix pendentes e repete os estornos em curso';

    public function handle(PaymentService $paymentService): int
    {
        $this->info("Ainda em aberto: {$paymentService->reconcile()}");

        return self::SUCCESS;
    }
}
