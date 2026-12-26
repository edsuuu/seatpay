<?php

declare(strict_types=1);

use App\Domain\PaymentStatusEnum;
use App\Domain\PaymentTarget;
use App\Domain\SessionStatusEnum;
use App\Livewire\Guest\Stubs;
use App\Livewire\Guest\Tab;
use App\Models\BillShare;
use App\Models\BillSplit;
use App\Models\FakeCharge;
use App\Models\Guest;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\TableSession;
use App\Services\Bill\BillService;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\House;

beforeEach(function (): void {
    House::build();
    $this->session = House::open();
    $this->secret = House::secret($this->session, 'Ana');
    $this->ana = House::guestOf($this->secret);
    $this->caioSecret = House::secret($this->session, 'Caio');
    $this->caio = House::guestOf($this->caioSecret);
});

function guestScreen(string $component, string $secret): Testable
{
    return Livewire::withCookie('seatpay_guest', $secret)->test($component, ['qrToken' => House::table()->qr_token]);
}

/**
 * Os canhotos da tela, somados: cada centavo aparece em um só.
 */
function stubTotalCents(Testable $screen): int
{
    preg_match_all('/data-testid="stub-amount">R\$ ([\d.]+),(\d\d)</', $screen->html(), $amounts, PREG_SET_ORDER);

    return array_sum(array_map(fn (array $amount): int => (int) (str_replace('.', '', $amount[1]).$amount[2]), $amounts));
}

test('touching a free item takes one unit and the first touch wins', function (): void {
    House::order($this->caio, ['Caipirinha' => 2]);
    $unitId = OrderItem::query()->min('id');

    $screen = guestScreen(Tab::class, $this->secret)
        ->call('claim', $unitId, $this->caio->id)
        ->assertDispatched('bill-changed');
    expect(OrderItem::query()->orderBy('id')->pluck('guest_id')->all())->toBe([$this->ana->id, $this->caio->id]);

    guestScreen(Tab::class, House::secret($this->session, 'Rui'))
        ->call('claim', $unitId, $this->caio->id)
        ->assertSee('Este item mudou agora há pouco');
    expect(OrderItem::query()->find($unitId)?->guest_id)->toBe($this->ana->id);

    $screen->call('$refresh')->assertSeeInOrder(['Caipirinha', 'seu', 'Caipirinha', 'de Caio']);
});

test('an item someone is paying shows locked with the nickname, and touching it is refused', function (): void {
    House::order($this->caio, ['Caipirinha' => 1]);
    House::pix($this->caio);

    guestScreen(Tab::class, $this->secret)
        ->assertSee('Caio está pagando')
        ->assertDontSeeHtml('wire:click="claim(')
        ->call('claim', OrderItem::query()->sole()->id, $this->caio->id)
        ->assertSee('Este item mudou');
    expect(OrderItem::query()->sole()->guest_id)->toBe($this->caio->id);
});

test('the stubs always add up to the bill', function (): void {
    House::order($this->ana, ['Caipirinha' => 2]);
    House::order($this->caio, ['Batata frita' => 1]);
    House::orderForTable($this->session, ['Suco de laranja' => 1]);
    $total = fn (): int => House::bill($this->session)->totalCents;
    expect(stubTotalCents(guestScreen(Stubs::class, $this->secret)))->toBe($total());

    House::approve(House::pix($this->caio, PaymentTarget::stub($this->caio->id)));
    guestScreen(Stubs::class, $this->secret)->set('parts', '3')->call('split')->assertSee('Conta dividida em 3 partes');
    House::approve(House::pix($this->caio, PaymentTarget::share(BillShare::query()->min('id'))));
    House::order($this->ana, ['Suco de laranja' => 3]);
    House::pix($this->caio);
    expect(stubTotalCents(guestScreen(Stubs::class, $this->secret)))->toBe($total());
});

test('the own stub pays only the own items, and the rest of the table goes along when asked', function (): void {
    House::order($this->ana, ['Caipirinha' => 1]);
    House::order($this->caio, ['Batata frita' => 1]);

    guestScreen(Stubs::class, $this->secret)->call('payMine', 2200)->assertSee('Pagamento simulado')->assertSee('R$ 22,00');
    expect(Payment::query()->sole()->amount_cents)->toBe(2200);

    guestScreen(Stubs::class, $this->secret)->call('cancelPayment')->assertSee('O Pix foi cancelado')
        ->set('withRest', true)->assertSee('R$ 46,00')
        ->call('payMine', 2200)->assertSee('A conta mudou')
        ->call('payMine', 4600)->assertSet('withRest', false);
    expect(Payment::query()->where('status', PaymentStatusEnum::Pending)->sole()->amount_cents)->toBe(4600);
});

test('the ownerless stub pays only the items without an owner', function (): void {
    House::order($this->ana, ['Caipirinha' => 1]);
    House::orderForTable($this->session, ['Suco de laranja' => 1]);

    guestScreen(Stubs::class, $this->secret)->assertSee('itens sem dono')->call('payOwnerless', 1000);

    expect(Payment::query()->sole()->amount_cents)->toBe(1000);
});

test('the split is between 2 and 20 and can be undone while nobody took a part', function (): void {
    House::order($this->ana, ['Caipirinha' => 1]);
    $screen = guestScreen(Stubs::class, $this->secret);

    foreach (['1', '21', 'dois', ''] as $parts) {
        $screen->set('parts', $parts)->call('split')->assertHasErrors('parts');
    }
    $screen->set('parts', '2')->call('split')->assertHasNoErrors();
    $splitId = BillSplit::query()->sole()->id;
    $screen->call('undoSplit', $splitId);
    expect(BillSplit::query()->count())->toBe(0);

    $screen->call('split');
    House::pix($this->caio, PaymentTarget::share(BillShare::query()->min('id')));
    $screen->call('undoSplit', BillSplit::query()->sole()->id)->assertSee('Não dá mais para desfazer');
    expect(BillSplit::query()->count())->toBe(1);
});

test('nobody touches, splits or pays the tab of another table', function (): void {
    $neighborSession = House::open(2);
    $neighbor = House::guest($neighborSession, 'Bia');
    House::order($neighbor, ['Caipirinha' => 1]);
    guestScreen(Tab::class, $this->secret)->call('claim', OrderItem::query()->sole()->id, $neighbor->id)->assertSee('Este item mudou');

    expect(OrderItem::query()->sole()->guest_id)->toBe($neighbor->id);

    $split = app(BillService::class)->split($neighborSession->id, 2);
    guestScreen(Stubs::class, $this->secret)
        ->call('payShare', BillShare::query()->min('id'), 1100)->assertSee('Não há nada em aberto')
        ->call('undoSplit', $split->id)->assertSee('já foi desfeita');
    expect(Payment::query()->count())->toBe(0)->and(BillSplit::query()->count())->toBe(1);
});

test('each ending of the last Pix is explained on the own stub', function (PaymentStatusEnum $status, string $label): void {
    House::order($this->ana, ['Caipirinha' => 1]);
    $payment = House::pix($this->ana);
    OrderItem::query()->update(['payment_id' => null]);
    $payment->update(['status' => $status]);

    guestScreen(Stubs::class, $this->secret)->assertSeeHtml('data-testid="outcome"')->assertSee($label)->assertSee('Pagar');
})->with([
    [PaymentStatusEnum::Declined, 'recusado'],
    [PaymentStatusEnum::Expired, 'vencido'],
    [PaymentStatusEnum::Canceled, 'cancelado'],
    [PaymentStatusEnum::Refunded, 'devolvido'],
]);

test('the paying device asks the provider every two seconds, and learns a refusal without any notice', function (): void {
    House::order($this->ana, ['Caipirinha' => 1]);
    $screen = guestScreen(Stubs::class, $this->secret)
        ->assertSeeHtml('wire:key="poll-open" wire:poll.4s')
        ->call('payMine', 2200)
        ->assertSeeHtml('wire:key="poll-paying" wire:poll.2s="checkPayment"');
    FakeCharge::query()->update(['status' => PaymentStatusEnum::Declined]);

    $screen->call('checkPayment')->assertDispatched('bill-changed')->assertSee('O banco recusou o Pix');
    expect(House::bill($this->session)->dueCents)->toBe(2200);
});

test('opening the tab settles an expired Pix without the scheduler', function (): void {
    House::order($this->ana, ['Caipirinha' => 1]);
    $payment = House::pix($this->ana);
    $payment->update(['expires_at' => now()->subMinute()]);

    guestScreen(Tab::class, $this->secret);

    expect($payment->refresh()->status)->toBe(PaymentStatusEnum::Expired)
        ->and(House::bill($this->session)->dueCents)->toBe(2200);
});

test('the paid tab becomes a receipt with the simulated notice, and the receipt address opens it', function (): void {
    House::order($this->ana, ['Caipirinha' => 1]);
    House::approve(House::pix($this->ana));

    $this->withCookie('seatpay_guest', $this->secret)
        ->get(route('table.receipt', House::table()->qr_token))
        ->assertOk()
        ->assertSee('Conta fechada')
        ->assertSee('Pagamento simulado')
        ->assertSeeHtml('data-state="paid"')
        ->assertDontSee('Em obra');
});

test('a tab closed by the house without a payment is not stamped as paid', function (): void {
    TableSession::query()->whereKey($this->session->id)->update(['status' => SessionStatusEnum::Closed, 'open_table_id' => null, 'closed_at' => now(), 'total_cents' => 0, 'paid_cents' => 0]);

    guestScreen(Tab::class, $this->secret)->assertSee('sem nada para pagar')->assertDontSeeHtml('data-testid="paid-stamp"');
});

test('a removed device loses the bill at once', function (): void {
    House::order($this->ana, ['Caipirinha' => 1]);
    $screen = guestScreen(Stubs::class, $this->secret)->assertSee('R$ 22,00');
    Guest::query()->whereKey($this->ana->id)->update(['revoked_at' => now()]);

    $screen->call('$refresh')->assertDontSee('R$ 22,00');
});
