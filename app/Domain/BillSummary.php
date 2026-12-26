<?php

declare(strict_types=1);

namespace App\Domain;

final readonly class BillSummary
{
    private function __construct(
        public int $totalCents,
        public int $paidCents,
        public int $inProgressCents,
        public int $dueCents,
    ) {}

    /**
     * Cada unidade não cancelada, com a situação do pagamento que a segura; sem pagamento, ela falta.
     *
     * @param  iterable<array{price_cents: int, payment_status: ?PaymentStatusEnum}>  $units
     */
    public static function fromUnits(iterable $units): self
    {
        $paidCents = 0;
        $inProgressCents = 0;
        $dueCents = 0;
        foreach ($units as $unit) {
            match ($unit['payment_status']) {
                PaymentStatusEnum::Approved => $paidCents += $unit['price_cents'],
                PaymentStatusEnum::Pending, PaymentStatusEnum::Refunding => $inProgressCents += $unit['price_cents'],
                default => $dueCents += $unit['price_cents'],
            };
        }

        return new self($paidCents + $inProgressCents + $dueCents, $paidCents, $inProgressCents, $dueCents);
    }

    /**
     * Comanda sem nada pago não se fecha sozinha: pode estar vazia, esperando o primeiro pedido.
     */
    public function isSettled(): bool
    {
        return $this->paidCents > 0 && $this->inProgressCents === 0 && $this->dueCents === 0;
    }
}
