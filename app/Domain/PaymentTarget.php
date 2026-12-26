<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * O que a pessoa quer pagar: a mesa toda, o canhoto de alguém (sem dono, o da mesa) ou uma parte igual.
 */
final readonly class PaymentTarget
{
    private function __construct(
        public PaymentTargetEnum $type,
        public ?int $id = null,
    ) {}

    public static function table(): self
    {
        return new self(PaymentTargetEnum::Table);
    }

    public static function stub(?int $guestId): self
    {
        return new self(PaymentTargetEnum::Stub, $guestId);
    }

    public static function share(int $shareId): self
    {
        return new self(PaymentTargetEnum::Share, $shareId);
    }

    public function key(): string
    {
        return "{$this->type->value}:{$this->id}";
    }
}
