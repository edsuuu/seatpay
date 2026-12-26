<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Domain\BusinessRuleException;
use App\Models\Guest;
use App\Services\Tables\TableSessionService;
use Livewire\Attributes\Locked;

trait IdentifiesGuest
{
    #[Locked]
    public string $qrToken = '';

    /**
     * O aparelho vem do cookie a cada requisição, nunca de propriedade da tela.
     */
    protected function currentGuest(): ?Guest
    {
        $service = app(TableSessionService::class);

        return $service->guestAt($service->tableAt($this->qrToken), request()->cookie((string) config('seatpay.guest_cookie')));
    }

    /**
     * @throws BusinessRuleException
     */
    protected function requireGuest(): Guest
    {
        return $this->currentGuest() ?? throw new BusinessRuleException('Entre na comanda com o código da mesa.');
    }
}
