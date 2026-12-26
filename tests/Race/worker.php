<?php

declare(strict_types=1);

use App\Domain\BusinessRuleException;
use App\Domain\PaymentStatusEnum;
use App\Domain\StaffRoleEnum;
use App\Gateways\Payments\FakeGateway;
use App\Models\Guest;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\TableSession;
use App\Services\Bill\BillService;
use App\Services\Payments\PaymentService;
use App\Services\Tables\TableSessionService;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\House;

/*
 * Um processo da corrida: sobe a aplicação, avisa que está pronto, espera a largada pela entrada
 * padrão e escreve o resultado. Uso: php worker.php <cenário> <argumentos em JSON> <número>
 */

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

$arguments = json_decode($argv[2], true, 8, JSON_THROW_ON_ERROR);
$number = (int) $argv[3];
DB::connection()->getPdo();

echo "ready\n";
fgets(STDIN);

$session = fn (): TableSession => TableSession::query()->findOrFail($arguments['session']);
$guest = fn (): Guest => $session()->guests()->orderBy('id')->get()[$number % 4];

$deliver = function (string $chargeId, string $eventId) use ($app): void {
    $status = $app->make(HttpKernel::class)->handle(app(FakeGateway::class)->signedNotice($chargeId, $eventId))->getStatusCode();
    $app->instance('request', Request::create('/'));
    if ($status !== 204) {
        throw new RuntimeException("notice answered {$status}");
    }
};

/*
 * Paga o que faltar agora. Perder a disputa é resultado esperado; outro erro derruba o processo.
 */
$pay = function () use ($session, $guest, $deliver, $number): string {
    try {
        $dueCents = app(BillService::class)->summary($session())->dueCents;
        $payment = app(PaymentService::class)->startTable($guest(), Str::random(40), $dueCents);
    } catch (BusinessRuleException) {
        return 'refused';
    }

    app(FakeGateway::class)->approve((string) $payment->provider_charge_id);
    $deliver((string) $payment->provider_charge_id, "repeated-{$payment->id}");
    $deliver((string) $payment->provider_charge_id, "repeated-{$payment->id}");
    $deliver((string) $payment->provider_charge_id, "again-{$payment->id}-{$number}");

    return 'paid';
};

$order = function () use ($guest): string {
    try {
        House::order($guest(), ['Suco de laranja' => 1]);
    } catch (BusinessRuleException) {
        return 'refused';
    }

    return 'ordered';
};

/*
 * Ler, decidir e gravar, sem trava e sem condição. A pausa é o tempo que a rede e o código teriam no meio.
 */
$naivePay = function () use ($session, $guest): string {
    $items = app(BillService::class)->freeItems($session())->get();
    if ($items->isEmpty()) {
        return 'refused';
    }
    usleep(20_000);
    $payment = Payment::query()->create([
        'table_session_id' => $session()->id, 'guest_id' => $guest()->id, 'method' => 'pix',
        'amount_cents' => (int) $items->sum('price_cents'), 'status' => PaymentStatusEnum::Approved,
        'client_token' => Str::random(40), 'request_hash' => '', 'reference' => Str::random(40),
    ]);
    OrderItem::query()->whereKey($items->modelKeys())->update(['payment_id' => $payment->id]);

    return 'paid';
};

$open = function () use ($arguments): string {
    try {
        app(TableSessionService::class)->open($arguments['table'], House::staff(StaffRoleEnum::Waiter));
    } catch (BusinessRuleException) {
        return 'refused';
    }

    return 'opened';
};

echo match ($argv[1]) {
    'open' => $open(),
    'pay' => $pay(),
    'naive-pay' => $naivePay(),
    'mixed' => $number % 2 === 0 ? $order().'+'.$pay() : $pay().'+'.$order(),
};
