<?php

declare(strict_types=1);

namespace App\Livewire\Simulator;

use App\Domain\BusinessRuleException;
use App\Domain\Money;
use App\Domain\PaymentStatusEnum;
use App\Gateways\Payments\FakeGateway;
use App\Livewire\Concerns\GuardsActions;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A tela do provedor simulado, no lugar do aplicativo do banco. Por isso é a única que fala com o provedor.
 */
final class Pix extends Component
{
    use GuardsActions;

    #[Locked]
    public string $chargeId = '';

    public function mount(string $chargeId): void
    {
        abort_unless(config('seatpay.payment.provider') === 'fake', 404);
        $this->chargeId = $chargeId;
    }

    public function approve(FakeGateway $gateway): void
    {
        $this->attempt(function () use ($gateway): void {
            if (! $gateway->approve($this->chargeId)) {
                throw new BusinessRuleException('Este Pix já foi pago ou venceu.');
            }
        });
    }

    public function decline(FakeGateway $gateway): void
    {
        $this->attempt(function () use ($gateway): void {
            if (! $gateway->decline($this->chargeId)) {
                throw new BusinessRuleException('Este Pix já terminou.');
            }
        });
    }

    public function render(FakeGateway $gateway): View
    {
        $charge = $gateway->findCharge($this->chargeId) ?? abort(404);
        [$stamp, $explanation] = match ($charge->status) {
            PaymentStatusEnum::Approved => ['pago', 'Pode voltar para a comanda.'],
            PaymentStatusEnum::Declined => ['recusado', 'Volte para a comanda para tentar de novo.'],
            PaymentStatusEnum::Canceled => ['cancelado', 'Quem pediu este Pix desistiu dele na comanda.'],
            PaymentStatusEnum::Refunded => ['devolvido', 'O dinheiro simulado voltou para quem pagou.'],
            default => ['vencido', 'O prazo passou. Volte para a comanda e gere outro.'],
        };

        return view('livewire.simulator.pix', [
            'amount' => Money::format($charge->amountCents),
            'isPending' => $charge->status === PaymentStatusEnum::Pending && $charge->expiresAt->isFuture(),
            'stamp' => $stamp,
            'explanation' => $explanation,
        ]);
    }
}
