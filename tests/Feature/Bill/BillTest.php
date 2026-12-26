<?php

declare(strict_types=1);

use App\Domain\BusinessRuleException;
use App\Domain\PaymentTarget;
use App\Models\BillShare;
use App\Models\BillSplit;
use App\Models\OrderItem;
use App\Services\Bill\BillService;
use App\Services\Tables\TableSessionService;
use Tests\Support\House;
use Tests\Support\Invariants;

beforeEach(function (): void {
    House::build();
    $this->bills = app(BillService::class);
    $this->session = House::open();
    $this->ana = House::guest($this->session, 'Ana');
    $this->caio = House::guest($this->session, 'Caio');
    House::order($this->ana, ['Batata frita' => 1, 'Caipirinha' => 1]);
    $this->itemOfAna = OrderItem::query()->orderBy('id')->firstOrFail();
});

afterEach(function (): void {
    expect(Invariants::violations())->toBe([]);
});

test('touching a free unit moves it to the other stub', function (): void {
    House::orderForTable($this->session, ['Suco de laranja' => 1]);
    $orderedByWaiter = OrderItem::query()->whereNull('guest_id')->sole();
    expect(House::bill($this->session)->stubs)->toBe([$this->ana->id => 4600, 0 => 1000]);

    $this->bills->claimItem($this->caio, $orderedByWaiter->id, null);
    $this->bills->claimItem($this->caio, $this->itemOfAna->id, $this->ana->id);

    expect(House::bill($this->session)->stubs)->toEqual([$this->caio->id => 3400, $this->ana->id => 2200])
        ->and(House::bill($this->session)->totalCents)->toBe(5600);
});

test('the first touch wins, and who saw another owner is told', function (): void {
    $davi = House::guest($this->session, 'Davi');
    $this->bills->claimItem($this->caio, $this->itemOfAna->id, $this->ana->id);

    expect(fn () => $this->bills->claimItem($davi, $this->itemOfAna->id, $this->ana->id))->toThrow(BusinessRuleException::class, 'mudou')
        ->and($this->itemOfAna->refresh()->guest_id)->toBe($this->caio->id);
});

test('a unit being paid, paid, split or of another table does not change owner', function (): void {
    $neighbor = House::guest(House::open(2), 'Bia');
    expect(fn () => $this->bills->claimItem($neighbor, $this->itemOfAna->id, $this->ana->id))->toThrow(BusinessRuleException::class);

    $payment = House::pix($this->ana, PaymentTarget::stub($this->ana->id));
    expect(fn () => $this->bills->claimItem($this->caio, $this->itemOfAna->id, $this->ana->id))->toThrow(BusinessRuleException::class);

    House::order($this->caio, ['Suco de laranja' => 2]);
    House::approve($payment);
    expect(fn () => $this->bills->claimItem($this->caio, $this->itemOfAna->id, $this->ana->id))->toThrow(BusinessRuleException::class);

    $this->bills->split($this->session->id, 2);
    $itemOfCaio = OrderItem::query()->where('guest_id', $this->caio->id)->firstOrFail();
    expect(fn () => $this->bills->claimItem($this->ana, $itemOfCaio->id, $this->caio->id))->toThrow(BusinessRuleException::class);
});

test('a removed device claims nothing', function (): void {
    app(TableSessionService::class)->removeGuest($this->session->id, $this->caio->id);

    expect(fn () => $this->bills->claimItem($this->caio, $this->itemOfAna->id, $this->ana->id))->toThrow(BusinessRuleException::class, 'saiu da comanda');
});

test('an equal split is a picture of the free units, and later orders stay out of it', function (): void {
    $split = $this->bills->split($this->session->id, 3);
    House::order($this->caio, ['Suco de laranja' => 1]);
    $bill = House::bill($this->session);

    expect($split->shares()->orderBy('id')->pluck('amount_cents')->all())->toBe([1534, 1533, 1533])
        ->and([$bill->totalCents, $bill->dueCents, $bill->openSharesCents, $bill->stubs])->toBe([5600, 5600, 4600, [$this->caio->id => 1000]]);
});

test('a second split takes only what the first left out', function (): void {
    $this->bills->split($this->session->id, 2);
    House::order($this->caio, ['Suco de laranja' => 1]);
    $second = $this->bills->split($this->session->id, 4);

    expect($second->amount_cents)->toBe(1000)
        ->and(BillShare::query()->count())->toBe(6);
});

test('a split needs 2 to 20 people, something to split and a cent for each', function (): void {
    expect(fn () => $this->bills->split($this->session->id, 1))->toThrow(BusinessRuleException::class, '2 a 20')
        ->and(fn () => $this->bills->split($this->session->id, 21))->toThrow(BusinessRuleException::class, '2 a 20')
        ->and(fn () => $this->bills->split(House::open(2)->id, 2))->toThrow(BusinessRuleException::class, 'nada em aberto');

    OrderItem::query()->update(['price_cents' => 1]);
    expect(fn () => $this->bills->split($this->session->id, 3))->toThrow(BusinessRuleException::class, 'pequeno demais')
        ->and(BillSplit::query()->count())->toBe(0);
});

test('undoing a split gives every unit back to its owner', function (): void {
    $split = $this->bills->split($this->session->id, 2);
    $this->bills->undoSplit($this->session->id, $split->id);

    expect(House::bill($this->session)->stubs)->toBe([$this->ana->id => 4600])
        ->and(BillShare::query()->count() + BillSplit::query()->count())->toBe(0)
        ->and(fn () => $this->bills->undoSplit($this->session->id, $split->id))->toThrow(BusinessRuleException::class, 'já foi desfeita');
});

test('a split with a share taken is not undone, nor one of another table', function (): void {
    $split = $this->bills->split($this->session->id, 2);
    expect(fn () => $this->bills->undoSplit(House::open(2)->id, $split->id))->toThrow(BusinessRuleException::class);

    House::pix($this->caio, PaymentTarget::share($split->shares()->firstOrFail()->id));
    expect(fn () => $this->bills->undoSplit($this->session->id, $split->id))->toThrow(BusinessRuleException::class, 'Não dá mais');
});
