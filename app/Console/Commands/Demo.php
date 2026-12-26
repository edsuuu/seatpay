<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\BusinessRuleException;
use App\Domain\Money;
use App\Domain\PaymentMethodEnum;
use App\Domain\PaymentTarget;
use App\Domain\StaffRoleEnum;
use App\Gateways\Payments\FakeGateway;
use App\Models\BillShare;
use App\Models\DiningTable;
use App\Models\Guest;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Station;
use App\Models\TableSession;
use App\Models\User;
use App\Services\Bill\BillService;
use App\Services\Cart\CartService;
use App\Services\Closing\DayClosingService;
use App\Services\Kitchen\KitchenService;
use App\Services\Orders\OrderService;
use App\Services\Payments\PaymentService;
use App\Services\Tables\TableSessionService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Throwable;

/**
 * A noite passa pelos mesmos serviços das telas, com o relógio adiantado à mão e sorteio de semente fixa: rodar de
 * novo dá as mesmas mesas, os mesmos pedidos e a mesma fita. Só os segredos (QR, código, cobrança) mudam.
 */
final class Demo extends Command
{
    private const int SEED = 20261226;

    private const int VISITS = 14;

    private const array NICKNAMES = ['Ana', 'Caio', 'Bia', 'Rui', 'Lara', 'Téo', 'Iara', 'Nando', 'Cida', 'Zeca', 'Malu', 'Beto'];

    protected $signature = 'seatpay:demo {--night : Gera também uma noite de movimento e deixa uma mesa aberta}';

    protected $description = 'Carrega a casa de exemplo numa base vazia';

    private Randomizer $randomizer;

    public function __construct(
        private readonly TableSessionService $tables,
        private readonly CartService $carts,
        private readonly OrderService $orders,
        private readonly KitchenService $kitchen,
        private readonly BillService $bills,
        private readonly DayClosingService $closings,
    ) {
        parent::__construct();
    }

    /**
     * @throws Throwable
     */
    public function handle(): int
    {
        if (User::query()->exists() || Station::query()->exists()) {
            $this->error('A base já tem dados. A demonstração só entra em base vazia: php artisan migrate:fresh');

            return self::FAILURE;
        }

        app(DemoSeeder::class)->run();
        $this->info(sprintf('Casa de exemplo: %d mesas, %d itens, %d pessoas.', DiningTable::query()->count(), MenuItem::query()->count(), User::query()->count()));
        $this->line('Entre em '.route('login').' com gerente@seatpay.test e a senha '.DatabaseSeeder::PASSWORD);

        if ($this->option('night') === true) {
            $this->night();
        }

        return self::SUCCESS;
    }

    /**
     * @throws Throwable
     */
    private function night(): void
    {
        $this->randomizer = new Randomizer(new Mt19937(self::SEED));
        $start = Carbon::now((string) config('seatpay.timezone'))->subDay()->setTime(19, 0)->utc();
        $tableIds = DiningTable::query()->orderBy('id')->pluck('id')->all();

        try {
            foreach (range(0, self::VISITS - 1) as $visit) {
                Carbon::setTestNow($start->copy()->addMinutes($visit * 14));
                $this->pay($visit, $this->visit($tableIds[($visit * 5) % count($tableIds)], $this->randomizer->getInt(2, 4), $this->randomizer->getInt(2, 3)));
            }
            Carbon::setTestNow($start->copy()->addHours(6));
            $closing = $this->closings->close($this->staff(StaffRoleEnum::Cashier))->refresh();
            $this->info("Noite de ontem: {$closing->sessions_count} comandas, {$closing->sold_items_count} itens, ".Money::format($closing->total_cents).' na fita.');

            Carbon::setTestNow();
            Carbon::setTestNow(Carbon::now()->subMinutes(50));
            $session = $this->visit($tableIds[3], 4, 2);
            Carbon::setTestNow();
            Carbon::setTestNow(Carbon::now()->subMinutes(5));
            $this->order($session->guests()->firstOrFail());
        } finally {
            Carbon::setTestNow();
        }

        $this->info("{$session->diningTable->name} ficou aberta, código {$session->pin}, com ".Money::format($this->bills->summary($session)->dueCents).' para dividir.');
        $this->line('Endereço da mesa: '.route('table.show', $session->diningTable->qr_token));
    }

    /**
     * Abre a mesa, as pessoas entram e cada rodada passa pela cozinha e pelo bar até ser entregue.
     *
     * @throws Throwable
     */
    private function visit(int $tableId, int $people, int $rounds): TableSession
    {
        $session = $this->tables->open($tableId, $this->staff(StaffRoleEnum::Waiter));
        foreach (array_slice($this->randomizer->shuffleArray(self::NICKNAMES), 0, $people) as $nickname) {
            $this->tables->join($session->diningTable, $session->pin, $nickname);
        }

        foreach (range(1, $rounds) as $round) {
            $orders = [];
            foreach ($session->guests()->orderBy('id')->get() as $guest) {
                $orders[] = $this->order($guest);
            }
            if ($round === 1) {
                $water = MenuItem::query()->where('name', 'Água com gás')->firstOrFail();
                $orders[] = $this->orders->placeForTable($session->id, $this->staff(StaffRoleEnum::Waiter), [
                    ['menu_item_id' => $water->id, 'option_ids' => [], 'note' => '', 'quantity' => 1],
                ], Str::random(40));
            }
            $this->serve($orders);
        }

        return $session;
    }

    /**
     * @throws Throwable
     */
    private function order(Guest $guest): Order
    {
        $this->wait(1, 3);
        $items = MenuItem::query()->with('optionGroups.options')->orderBy('id')->get()->all();
        foreach (array_slice($this->randomizer->shuffleArray($items), 0, $this->randomizer->getInt(1, 2)) as $item) {
            $optionIds = [];
            foreach ($item->optionGroups as $group) {
                $quantity = $this->randomizer->getInt($group->min_select, $group->max_select);
                $optionIds = [...$optionIds, ...array_slice($this->randomizer->shuffleArray($group->options->pluck('id')->all()), 0, $quantity)];
            }
            $this->carts->add($guest, $item->id, $optionIds, '', $this->randomizer->getInt(1, 5) === 1 ? 2 : 1);
        }

        return $this->orders->place($guest, Str::random(40));
    }

    /**
     * @param  array<int, Order>  $orders
     */
    private function serve(array $orders): void
    {
        $stationIds = Station::query()->orderBy('id')->pluck('id')->all();
        foreach (['start', 'ready'] as $step) {
            $this->wait(3, 7);
            foreach ($orders as $order) {
                foreach ($stationIds as $stationId) {
                    $this->kitchen->{$step}($order->id, $stationId);
                }
            }
        }
        $this->wait(1, 2);
        foreach ($orders as $order) {
            foreach (OrderItem::query()->where('order_id', $order->id)->distinct()->pluck('line') as $line) {
                $this->kitchen->deliver($order->id, $line);
            }
        }
    }

    /**
     * Quatro jeitos de fechar a conta, um por vez: cada um o seu, um paga tudo, dividir por igual e no caixa. A
     * primeira mesa ainda cancela um item, e a quinta tem um Pix estornado e pago de novo.
     *
     * @throws Throwable
     */
    private function pay(int $visit, TableSession $session): void
    {
        $guests = $session->guests()->orderBy('id')->get();
        $payer = $guests->firstOrFail();
        if ($visit === 0) {
            $this->orders->cancelItem($session->items()->orderBy('id')->firstOrFail()->id, $this->staff(StaffRoleEnum::Cashier), 'Veio frio e a mesa desistiu');
        }
        if ($visit === 4) {
            $mistake = $this->pix($payer, PaymentTarget::stub($payer->id), $this->bills->summary($session)->stubs[$payer->id] ?? 0);
            app(PaymentService::class)->refund($mistake, $this->staff(StaffRoleEnum::Cashier), 'Pagou a conta da pessoa errada');
        }

        match ($visit % 4) {
            0 => $this->payStubs($session, $guests->all()),
            1 => $this->pix($payer, PaymentTarget::table(), $this->bills->summary($session)->dueCents),
            2 => $this->payShares($session, $guests->all()),
            default => $this->receive($session, $visit % 8 === 3 ? PaymentMethodEnum::Cash : PaymentMethodEnum::Card),
        };
        $this->wait(1, 2);
    }

    /**
     * Cada um paga o seu; o que ficou sem dono, a primeira pessoa leva.
     *
     * @param  array<int, Guest>  $guests
     *
     * @throws Throwable
     */
    private function payStubs(TableSession $session, array $guests): void
    {
        foreach ($guests as $guest) {
            $cents = $this->bills->summary($session)->stubs[$guest->id] ?? 0;
            if ($cents > 0) {
                $this->pix($guest, PaymentTarget::stub($guest->id), $cents);
            }
        }
        $dueCents = $this->bills->summary($session)->dueCents;
        if ($dueCents > 0) {
            $this->pix($guests[0], PaymentTarget::table(), $dueCents);
        }
    }

    /**
     * @param  array<int, Guest>  $guests
     *
     * @throws Throwable
     */
    private function payShares(TableSession $session, array $guests): void
    {
        $this->bills->split($session->id, count($guests));
        $shares = BillShare::query()->whereRelation('billSplit', 'table_session_id', $session->id)->orderBy('id')->get();
        foreach ($shares as $index => $share) {
            $this->pix($guests[$index], PaymentTarget::share($share->id), $share->amount_cents);
        }
    }

    /**
     * @throws BusinessRuleException
     * @throws Throwable
     */
    private function receive(TableSession $session, PaymentMethodEnum $method): void
    {
        app(PaymentService::class)->receive($session->id, $this->staff(StaffRoleEnum::Cashier), PaymentTarget::table(), $method, Str::random(40), $this->bills->summary($session)->dueCents);
    }

    /**
     * O Pix do cliente, aprovado pelo banco de mentira.
     *
     * @throws Throwable
     */
    private function pix(Guest $guest, PaymentTarget $target, int $cents): Payment
    {
        $payment = app(PaymentService::class)->start($guest, $target, Str::random(40), $cents);
        app(FakeGateway::class)->approve((string) $payment->provider_charge_id);

        return $payment->refresh();
    }

    private function staff(StaffRoleEnum $role): User
    {
        return User::query()->where('role', $role)->firstOrFail();
    }

    private function wait(int $minimum, int $maximum): void
    {
        Carbon::setTestNow(Carbon::now()->addMinutes($this->randomizer->getInt($minimum, $maximum)));
    }
}
