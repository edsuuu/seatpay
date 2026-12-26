<?php

declare(strict_types=1);

use App\Domain\PaymentStatusEnum;
use App\Livewire\Simulator\Pix;
use Livewire\Livewire;
use Tests\Support\House;

test('the simulator refuses a Pix the way a bank would, once', function (): void {
    House::build();
    $guest = House::guest(House::open(), 'Ana');
    House::order($guest, ['Caipirinha' => 1]);
    $payment = House::pix($guest);

    Livewire::test(Pix::class, ['chargeId' => (string) $payment->provider_charge_id])
        ->assertSee('Pagamento simulado')
        ->call('decline')->assertSee('recusado')
        ->call('approve')->assertSee('já foi pago ou venceu');

    expect($payment->refresh()->status)->toBe(PaymentStatusEnum::Declined);
});
