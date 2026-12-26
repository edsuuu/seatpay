<?php

declare(strict_types=1);

namespace App\Domain;

final readonly class BillSummary
{
    /**
     * @param  array<int, int>  $stubs  canhotos em aberto, por pessoa; a chave 0 é o da mesa, das unidades sem dono
     */
    private function __construct(
        public int $totalCents,
        public int $paidCents,
        public int $inProgressCents,
        public int $dueCents,
        public array $stubs,
        public int $openSharesCents,
    ) {}

    /**
     * Cada coisa que se paga: unidade fora de divisão ou parte de divisão, com a situação do pagamento que a
     * segura. Sem pagamento, ela falta. Os canhotos e as partes em aberto somam o que falta.
     *
     * @param  iterable<array{price_cents: int, payment_status: ?PaymentStatusEnum, guest_id?: ?int, is_share?: bool}>  $units
     */
    public static function fromUnits(iterable $units): self
    {
        $paidCents = 0;
        $inProgressCents = 0;
        $openSharesCents = 0;
        $stubs = [];
        foreach ($units as $unit) {
            if ($unit['payment_status'] === PaymentStatusEnum::Approved) {
                $paidCents += $unit['price_cents'];
            } elseif ($unit['payment_status']?->isLive()) {
                $inProgressCents += $unit['price_cents'];
            } elseif ($unit['is_share'] ?? false) {
                $openSharesCents += $unit['price_cents'];
            } else {
                $owner = $unit['guest_id'] ?? 0;
                $stubs[$owner] = ($stubs[$owner] ?? 0) + $unit['price_cents'];
            }
        }
        $dueCents = $openSharesCents + (int) array_sum($stubs);

        return new self($paidCents + $inProgressCents + $dueCents, $paidCents, $inProgressCents, $dueCents, $stubs, $openSharesCents);
    }

    /**
     * Comanda sem nada pago não se fecha sozinha: pode estar vazia, esperando o primeiro pedido.
     */
    public function isSettled(): bool
    {
        return $this->paidCents > 0 && $this->inProgressCents === 0 && $this->dueCents === 0;
    }
}
