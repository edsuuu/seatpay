<?php

declare(strict_types=1);

use App\Domain\BusinessRuleException;
use App\Domain\PaymentMethodEnum;
use App\Domain\PaymentTarget;
use App\Domain\StaffRoleEnum;
use App\Models\DayClosing;
use App\Models\OrderItem;
use App\Models\TableSession;
use App\Services\Closing\DayClosingService;
use App\Services\Orders\OrderService;
use App\Services\Payments\PaymentService;
use App\Services\Tables\TableSessionService;
use Tests\Support\House;
use Tests\Support\Invariants;

beforeEach(function (): void {
    House::build();
    $this->closings = app(DayClosingService::class);
    $this->cashier = House::staff(StaffRoleEnum::Cashier);
    $this->paidSession = function (int $table, PaymentMethodEnum $method = PaymentMethodEnum::Cash): TableSession {
        $session = House::open($table);
        House::orderForTable($session, ['Batata frita' => 1]);
        House::receive($session, method: $method);

        return $session->refresh();
    };
});

afterEach(function (): void {
    expect(Invariants::violations())->toBe([]);
});

test('the closing adds up what it marked: by method, refunds, sold and canceled items', function (): void {
    ($this->paidSession)(1);
    ($this->paidSession)(2, PaymentMethodEnum::Card);

    $session = House::open(3);
    $ana = House::guest($session, 'Ana');
    House::order($ana, ['Caipirinha' => 1, 'Suco de laranja' => 1]);
    app(OrderService::class)->cancelItem(OrderItem::query()->where('name', 'Suco de laranja')->sole()->id, $this->cashier, 'Acabou a laranja');
    House::orderForTable($session, ['Batata frita' => 1]);
    $refunded = House::approve(House::pix($ana, PaymentTarget::stub($ana->id)));
    app(PaymentService::class)->refund($refunded, $this->cashier, 'Engano');
    House::approve(House::pix($ana));

    $closing = $this->closings->close($this->cashier)->refresh();

    expect($closing->only('sessions_count', 'sold_items_count', 'canceled_items_count', 'total_cents', 'pix_cents', 'cash_cents', 'card_cents', 'refunded_cents'))->toBe([
        'sessions_count' => 3, 'sold_items_count' => 4, 'canceled_items_count' => 1, 'total_cents' => 9400,
        'pix_cents' => 4600, 'cash_cents' => 2400, 'card_cents' => 2400, 'refunded_cents' => 2200,
    ])
        ->and($this->closings->payments($closing)->pluck('amount_cents')->all())->toBe([2400, 2400, 2200, 4600])
        ->and($this->closings->payments($closing)[2]->refundedBy?->id)->toBe($this->cashier->id);
});

test('open tabs and payments on the way refuse the closing and are listed', function (): void {
    ($this->paidSession)(1);
    $session = House::open(2);
    $ana = House::guest($session, 'Ana');
    House::order($ana, ['Caipirinha' => 1]);
    House::pix($ana);

    expect(fn () => $this->closings->close($this->cashier))->toThrow(BusinessRuleException::class, 'Mesa 2 está aberta; Mesa 2 tem pagamento pendente')
        ->and($this->closings->blockers())->toHaveCount(2)
        ->and(DayClosing::query()->count())->toBe(0)
        ->and(TableSession::query()->whereNotNull('day_closing_id')->count())->toBe(0);
});

test('each tab enters one closing only, and the next one takes the later tabs', function (): void {
    $early = ($this->paidSession)(1);
    $first = $this->closings->close($this->cashier);
    expect(fn () => $this->closings->close($this->cashier))->toThrow(BusinessRuleException::class, 'Não há comanda esperando');

    $late = ($this->paidSession)(1);
    $second = $this->closings->close($this->cashier);

    expect([$early->refresh()->day_closing_id, $late->refresh()->day_closing_id])->toBe([$first->id, $second->id])
        ->and($second->refresh()->total_cents)->toBe(2400);
});

test('a tab closed by hand without consumption enters with zero', function (): void {
    app(TableSessionService::class)->close(House::open()->id, $this->cashier);

    expect($this->closings->close($this->cashier)->refresh()->only('sessions_count', 'total_cents'))->toBe(['sessions_count' => 1, 'total_cents' => 0]);
});
