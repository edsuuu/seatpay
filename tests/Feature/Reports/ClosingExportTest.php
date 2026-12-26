<?php

declare(strict_types=1);

use App\Domain\PaymentStatusEnum;
use App\Domain\PaymentTarget;
use App\Domain\StaffRoleEnum;
use App\Livewire\Manage\Reports;
use App\Models\DayClosing;
use App\Models\Payment;
use App\Services\Closing\DayClosingService;
use App\Services\Payments\PaymentService;
use Livewire\Livewire;
use Tests\Support\House;

beforeEach(function (): void {
    House::build();
    $this->cashier = House::staff(StaffRoleEnum::Cashier);
    $this->rows = function (DayClosing $closing): array {
        $content = $this->actingAs($this->cashier)->get(route('cashier.closing.export', $closing->id))->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->assertDownload("seatpay-fechamento-{$closing->id}.csv")->streamedContent();
        expect($content)->toStartWith("\u{FEFF}");
        $lines = explode("\n", mb_rtrim(mb_substr($content, 1)));
        $header = str_getcsv(array_shift($lines), ';', escape: '');

        return array_map(fn (string $line): array => array_combine($header, str_getcsv($line, ';', escape: '')), $lines);
    };
});

test('one line per payment, in cents and in reais, and the tape matches the sum', function (): void {
    House::receiveAll(1);
    $session = House::open(2);
    $ana = House::guest($session, 'Ana');
    House::order($ana, ['Caipirinha' => 1]);
    House::orderForTable($session, ['Batata frita' => 1]);
    $wrong = House::approve(House::pix($ana, PaymentTarget::stub($ana->id)));
    app(PaymentService::class)->refund($wrong, $this->cashier, 'Pagou errado');
    House::approve(House::pix($ana));

    $closing = app(DayClosingService::class)->close($this->cashier)->refresh();
    $rows = ($this->rows)($closing);
    $approved = Payment::query()->where('status', PaymentStatusEnum::Approved)->sum('amount_cents');

    expect($rows)->toHaveCount(3)
        ->and(array_column($rows, 'valor_centavos'))->toBe(['2200', '2200', '4600'])
        ->and(array_column($rows, 'valor_reais'))->toBe(['22,00', '22,00', '46,00'])
        ->and(array_column($rows, 'situacao'))->toBe(['pago', 'devolvido', 'pago'])
        ->and($rows[1]['motivo_do_estorno'])->toBe('Pagou errado')
        ->and($rows[1]['estornado_por'])->toBe($this->cashier->name)
        ->and($closing->total_cents)->toBe((int) $approved)
        ->and($closing->pix_cents + $closing->cash_cents + $closing->card_cents)->toBe((int) $approved);
});

test('text a person typed never opens as a formula', function (): void {
    foreach (['=1+1', '@SUM(A1)', '+55', '-Ana', 'Caio'] as $nickname) {
        $guest = House::guest(House::open(), $nickname);
        House::order($guest, ['Caipirinha' => 1]);
        House::approve(House::pix($guest));
    }
    House::table()->update(['name' => "\t=cmd"]);

    $rows = ($this->rows)(app(DayClosingService::class)->close($this->cashier));

    expect(array_column($rows, 'pago_por'))->toBe(["'=1+1", "'@SUM(A1)", "'+55", "'-Ana", 'Caio'])
        ->and(array_unique(array_column($rows, 'mesa')))->toBe(["'\t=cmd"]);
});

test('the manager sees the closings as tapes, newest first, twelve at a time', function (): void {
    foreach (range(1, 13) as $day) {
        House::receiveAll(1);
        app(DayClosingService::class)->close($this->cashier);
    }
    $ids = DayClosing::query()->orderByDesc('id')->pluck('id')->all();

    Livewire::actingAs(House::staff(StaffRoleEnum::Manager))->test(Reports::class)
        ->assertSeeInOrder(["Fechamento {$ids[0]}", "Fechamento {$ids[11]}", 'Mostrar mais antigos'])
        ->assertDontSeeHtml("fechamentos/{$ids[12]}/csv")
        ->call('more')
        ->assertSeeHtml("fechamentos/{$ids[12]}/csv")
        ->assertDontSee('Mostrar mais antigos');
});

test('without a closing the reports say so', function (): void {
    Livewire::actingAs(House::staff(StaffRoleEnum::Manager))->test(Reports::class)->assertSee('Nenhum dia foi fechado ainda');
});
