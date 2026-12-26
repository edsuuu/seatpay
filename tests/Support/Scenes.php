<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\ItemStatusEnum;
use App\Domain\PaymentStatusEnum;
use App\Domain\PaymentTarget;
use App\Domain\SessionStatusEnum;
use App\Domain\StaffRoleEnum;
use App\Gateways\Payments\FakeGateway;
use App\Gateways\Payments\FakeModeEnum;
use App\Models\BillShare;
use App\Models\DiningTable;
use App\Models\Guest;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Station;
use App\Models\TableSession;
use App\Services\Bill\BillService;
use App\Services\Cart\CartService;
use App\Services\Closing\DayClosingService;
use App\Services\Kitchen\KitchenService;
use App\Services\Payments\PaymentService;
use App\Services\Tables\TableSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Cada cena monta uma mesa nova, pelos serviços de verdade, e devolve o endereço e quem olha: o cookie do cliente ou o
 * e-mail da equipe.
 */
final class Scenes
{
    private const string LONG_NOTE = 'Sem cebola, sem tomate, pão bem tostado, molho à parte num potinho e, se der, corta no meio porque vamos dividir com a criança da mesa.';

    private DiningTable $table;

    private int $number;

    public function __construct()
    {
        if (MenuItem::query()->doesntExist()) {
            $this->wipe();
            House::build();
        }
        MenuItem::query()->update(['is_active' => true, 'is_available' => true]);
        $this->number = DiningTable::query()->count() + 1;
        $this->table = DiningTable::query()->create(['name' => "Mesa {$this->number}", 'qr_token' => Str::random(32)]);
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function closedTable(): array
    {
        MenuItem::query()->where('name', 'Caipirinha')->update(['is_available' => false]);

        return $this->show(null);
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function freeTable(): array
    {
        return $this->show(null);
    }

    /**
     * Uma mesa livre numa casa sem nada pendente: a fita do próximo fechamento só traz o que o teste fizer.
     *
     * @return array{path: string, cookie: ?string}
     */
    public function quietHouse(): array
    {
        $this->settle();
        if (TableSession::query()->where('status', SessionStatusEnum::Closed)->whereNull('day_closing_id')->exists()) {
            app(DayClosingService::class)->close(House::staff(StaffRoleEnum::Cashier));
        }

        return $this->freeTable();
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function entry(): array
    {
        House::open($this->number);

        return $this->show(null);
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function emptyMenu(): array
    {
        MenuItem::query()->update(['is_active' => false]);

        return $this->freshTab();
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function freshTab(): array
    {
        return $this->show(House::secret(House::open($this->number), 'Ana'));
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function toSend(): array
    {
        [$secret, $ana] = $this->party();
        $cart = app(CartService::class);
        $cart->add($ana, House::item('Sanduíche de pernil')->id, [House::option('Ciabatta'), House::option('Queijo')], self::LONG_NOTE, 1);
        $cart->add($ana, House::item('Suco de laranja')->id, [], '', 2);

        return $this->show($secret);
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function soldOutInCart(): array
    {
        $scene = $this->toSend();
        MenuItem::query()->where('name', 'Suco de laranja')->update(['is_available' => false]);

        return $scene;
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function ordered(): array
    {
        return $this->show($this->party()[0]);
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function split(): array
    {
        [$secret, , , $session] = $this->party();
        app(BillService::class)->split($session->id, 3);

        return $this->show($secret);
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function splitInProgress(): array
    {
        [$secret, $ana, $caio, $session] = $this->party();
        app(BillService::class)->split($session->id, 3);
        $shares = BillShare::query()->whereRelation('billSplit', 'table_session_id', $session->id)->orderBy('id')->get();
        House::approve(House::pix($caio, PaymentTarget::share($shares[0]->id)));
        House::pix(House::guest($session, 'Rui'), PaymentTarget::share($shares[1]->id));
        House::order($ana, ['Caipirinha' => 1]);

        return $this->show($secret);
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function splitInTwenty(): array
    {
        [$secret, , , $session] = $this->party();
        app(BillService::class)->split($session->id, 20);

        return $this->show($secret);
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function paying(): array
    {
        [$secret, $ana] = $this->party();
        House::pix($ana, PaymentTarget::stub($ana->id));

        return $this->show($secret);
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function someoneElsePaying(): array
    {
        [$secret, , $caio] = $this->party();
        House::pix($caio);

        return $this->show($secret);
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function declined(): array
    {
        [$secret, $ana] = $this->party();
        app(FakeGateway::class)->decline((string) House::pix($ana, PaymentTarget::stub($ana->id))->provider_charge_id);

        return $this->show($secret);
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function expired(): array
    {
        [$secret, $ana] = $this->party();
        $payment = House::pix($ana, PaymentTarget::stub($ana->id));
        $payment->update(['expires_at' => now()->subMinute()]);

        return $this->show($secret);
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function partlyPaid(): array
    {
        [$secret, $ana, $caio] = $this->party();
        House::approve(House::pix($ana, PaymentTarget::stub($ana->id)));
        House::pix($caio, PaymentTarget::stub($caio->id));

        return $this->show($secret);
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function paid(): array
    {
        [$secret, $ana, $caio] = $this->party();
        House::approve(House::pix($ana, PaymentTarget::stub($ana->id)));
        House::approve(House::pix($caio));

        return $this->show($secret);
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function receipt(): array
    {
        $scene = $this->paid();

        return [...$scene, 'path' => "{$scene['path']}/recibo"];
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function longText(): array
    {
        $session = House::open($this->number);
        $this->table->update(['name' => 'Varanda dos fundos, perto da jabuticabeira']);
        $secret = House::secret($session, 'Maximiliana da Praia');
        $guest = House::guestOf($secret);
        $friend = House::guest($session, 'Wwwwwwwwwwwwwwwwwwww');
        app(CartService::class)->add($guest, House::item('Sanduíche de pernil')->id, [House::option('Ciabatta'), House::option('Cebola na chapa'), House::option('Abacaxi')], self::LONG_NOTE, 20);
        House::order($guest, ['Bolinho de feijoada' => 20]);
        House::order($friend, ['Batata frita' => 20]);

        return $this->show($secret);
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function fortyLines(): array
    {
        [$secret, $ana, $caio] = $this->party();
        foreach (range(1, 9) as $round) {
            House::order($ana, ['Suco de laranja' => 1, 'Batata frita' => 2]);
            House::order($caio, ['Caipirinha' => 1, 'Bolinho de feijoada' => 1]);
        }

        return $this->show($secret);
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function login(): array
    {
        return ['path' => '/entrar', 'cookie' => null];
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function simulator(): array
    {
        return $this->simulatorOf($this->myCharge());
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    public function simulatorExpired(): array
    {
        $payment = $this->myCharge();
        DB::table('fake_charges')->where('id', $payment->provider_charge_id)->update(['expires_at' => now()->subMinute()]);

        return $this->simulatorOf($payment);
    }

    /**
     * Casa recém-instalada: só a equipe e as estações. A próxima cena repõe os dados do seed.
     *
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function emptyKitchen(): array
    {
        return $this->emptyHouse('station.board');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function emptyFloor(): array
    {
        return $this->emptyHouse('floor.tables');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function emptyCashier(): array
    {
        return $this->emptyHouse('cashier.sessions');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function emptyClosing(): array
    {
        return $this->emptyHouse('cashier.closing');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function emptyReports(): array
    {
        return $this->emptyHouse('manage.reports');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function emptyMenuEditor(): array
    {
        return $this->emptyHouse('manage.menu');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function emptyQrSheet(): array
    {
        return $this->emptyHouse('manage.qr-sheet');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function kitchenRail(): array
    {
        $this->settle();
        $session = House::open($this->number);
        $ana = House::guest($session, 'Ana');
        app(CartService::class)->add($ana, House::item('Sanduíche de pernil')->id, [House::option('Ciabatta'), House::option('Queijo')], self::LONG_NOTE, 2);
        $first = House::order($ana, ['Batata frita' => 1]);
        $first->forceFill(['created_at' => now()->subMinutes(16)])->save();
        $second = House::order(House::guest($session, 'Maximiliana da Praia'), ['Bolinho de feijoada' => 3]);
        $this->move($second, 'kitchen', 1);
        House::orderForTable($session, ['Batata frita' => 2, 'Bolinho de feijoada' => 1]);

        return $this->staffAt('cozinha@seatpay.test', 'station.board');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function kitchenOfThirty(): array
    {
        $this->settle();
        $session = House::open($this->number);
        foreach (range(1, 30) as $minutesAgo) {
            House::orderForTable($session, ['Batata frita' => 1 + $minutesAgo % 3])->forceFill(['created_at' => now()->subMinutes(31 - $minutesAgo)])->save();
        }

        return $this->staffAt('cozinha@seatpay.test', 'station.board');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function barForManager(): array
    {
        House::orderForTable(House::open($this->number), ['Caipirinha' => 3, 'Suco de laranja' => 1]);

        return $this->staffAt('gerente@seatpay.test', 'station.board', ['estacao' => 'bar']);
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function soldOutList(): array
    {
        MenuItem::query()->where('name', 'Batata frita')->update(['is_available' => false]);

        return $this->staffAt('cozinha@seatpay.test', 'station.sold-out');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function floorGrid(): array
    {
        [, , $caio] = $this->party();
        House::pix($caio);
        House::open((new self)->number);

        return $this->staffAt('garcom@seatpay.test', 'floor.tables');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function floorOfForty(): array
    {
        foreach (range(1, 40) as $count) {
            $last = new self;
        }
        $this->party();
        $last->table->update(['name' => 'Varanda dos fundos, perto da jabuticabeira']);

        return $this->staffAt('garcom@seatpay.test', 'floor.tables');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function floorFree(): array
    {
        return $this->staffAt('garcom@seatpay.test', 'floor.tables.show', ['diningTable' => $this->table->id]);
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function floorOpen(): array
    {
        $this->party();

        return $this->staffAt('garcom@seatpay.test', 'floor.tables.show', ['diningTable' => $this->table->id]);
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function floorLong(): array
    {
        $this->longText();

        return $this->staffAt('garcom@seatpay.test', 'floor.tables.show', ['diningTable' => $this->table->id]);
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function floorOrder(): array
    {
        House::open($this->number);
        MenuItem::query()->where('name', 'Caipirinha')->update(['is_available' => false]);

        return $this->staffAt('garcom@seatpay.test', 'floor.tables.order', ['diningTable' => $this->table->id]);
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function cashierSessions(): array
    {
        $this->settle();
        $this->partlyPaid();
        (new self)->ordered();
        House::open((new self)->number);

        return $this->staffAt('caixa@seatpay.test', 'cashier.sessions');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function cashierOfForty(): array
    {
        $this->settle();
        $this->longText();
        foreach (range(1, 39) as $count) {
            House::orderForTable(House::open((new self)->number), ['Caipirinha' => $count % 5 + 1]);
        }

        return $this->staffAt('caixa@seatpay.test', 'cashier.sessions');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function cashierDetail(): array
    {
        $this->settle();
        $this->partlyPaid();

        return $this->cashierAtTable();
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function cashierSplit(): array
    {
        $this->splitInProgress();

        return $this->cashierAtTable();
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function cashierRefund(): array
    {
        [, $ana] = $this->party();
        $payment = House::approve(House::pix($ana, PaymentTarget::stub($ana->id)));
        House::provider(FakeModeEnum::RefundDown);
        app(PaymentService::class)->refund($payment, House::staff(StaffRoleEnum::Cashier), 'Pagou a conta da pessoa errada');
        House::provider(null);

        return $this->cashierAtTable();
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function cashierLong(): array
    {
        $this->longText();

        return $this->cashierAtTable();
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function cashierPaid(): array
    {
        $this->paid();

        return $this->cashierAtTable();
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function closingBlocked(): array
    {
        $this->settle();
        $this->partlyPaid();

        return $this->staffAt('caixa@seatpay.test', 'cashier.closing');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function closingReady(): array
    {
        $this->paid();
        $this->settle();

        return $this->staffAt('caixa@seatpay.test', 'cashier.closing');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function reports(): array
    {
        foreach (range(1, 3) as $day) {
            (new self)->paid();
            $this->settle();
            app(DayClosingService::class)->close(House::staff(StaffRoleEnum::Cashier));
        }

        return $this->staffAt('gerente@seatpay.test', 'manage.reports');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function menuEditor(): array
    {
        MenuItem::query()->where('name', 'Suco de laranja')->update(['is_active' => false]);
        MenuItem::query()->where('name', 'Batata frita')->update(['is_available' => false]);

        return $this->staffAt('gerente@seatpay.test', 'manage.menu');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function menuOfSixty(): array
    {
        $categories = MenuCategory::query()->orderBy('id')->get();
        foreach (range(MenuItem::query()->count() + 1, 60) as $count) {
            $categories[$count % $categories->count()]->items()->create([
                'name' => $count === 60 ? 'Arroz de costela com agrião, farofa de alho e vinagrete da casa' : "Prato do dia {$count}",
                'price_cents' => 1000 + $count * 50,
            ]);
        }

        return $this->staffAt('gerente@seatpay.test', 'manage.menu');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function house(): array
    {
        return $this->staffAt('gerente@seatpay.test', 'manage.house');
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    public function qrSheet(): array
    {
        return $this->staffAt('gerente@seatpay.test', 'manage.qr-sheet');
    }

    /**
     * Encerra pelos serviços o que as outras cenas deixaram aberto: cancela o Pix parado, recebe o que falta e fecha.
     */
    private function settle(): void
    {
        $payments = app(PaymentService::class);
        $cashier = House::staff(StaffRoleEnum::Cashier);
        $payments->reconcile();
        foreach (Payment::query()->where('status', PaymentStatusEnum::Pending)->get() as $payment) {
            $payments->cancel($payment, $cashier);
        }
        foreach (TableSession::query()->where('status', SessionStatusEnum::Open)->get() as $session) {
            if (House::bill($session)->dueCents > 0) {
                House::receive($session);
            } else {
                app(TableSessionService::class)->close($session->id, $cashier);
            }
        }
        OrderItem::query()->whereIn('status', [ItemStatusEnum::Received, ItemStatusEnum::Preparing, ItemStatusEnum::Ready])->update(['status' => ItemStatusEnum::Delivered]);
    }

    /**
     * Linha por linha, e não migrate:fresh: refazer o arquivo do SQLite com o servidor aberto o corrompe.
     */
    private function wipe(): void
    {
        Schema::withoutForeignKeyConstraints(function (): void {
            foreach (Schema::getTableListing(schemaQualified: false) as $table) {
                if ($table !== 'migrations') {
                    DB::table($table)->delete();
                }
            }
        });
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    private function emptyHouse(string $route): array
    {
        $this->wipe();
        $kitchen = Station::query()->create(['name' => 'Cozinha', 'slug' => 'kitchen']);
        $bar = Station::query()->create(['name' => 'Bar', 'slug' => 'bar']);
        (new DatabaseSeeder)->people($kitchen, $bar);

        return $this->staffAt('gerente@seatpay.test', $route);
    }

    /**
     * @return array{path: string, cookie: ?string, staff: string}
     */
    private function cashierAtTable(): array
    {
        $session = TableSession::query()->where('dining_table_id', $this->table->id)->latest('id')->firstOrFail();

        return $this->staffAt('caixa@seatpay.test', 'cashier.sessions.show', ['tableSession' => $session->id]);
    }

    /**
     * @param  array<string, int|string>  $parameters
     * @return array{path: string, cookie: ?string, staff: string, table: string}
     */
    private function staffAt(string $email, string $route, array $parameters = []): array
    {
        return ['path' => route($route, $parameters, false), 'cookie' => null, 'staff' => $email, 'table' => $this->table->name];
    }

    /**
     * Ana e Caio na mesa, com itens em quatro situações e um pedido do garçom, sem dono.
     *
     * @return array{string, Guest, Guest, TableSession}
     */
    private function party(): array
    {
        $session = House::open($this->number);
        $secret = House::secret($session, 'Ana');
        $ana = House::guestOf($secret);
        $caio = House::guest($session, 'Caio');

        app(CartService::class)->add($ana, House::item('Sanduíche de pernil')->id, [House::option('Francês')], '', 1);
        $food = House::order($ana, []);
        $drinks = House::order($caio, ['Caipirinha' => 2]);
        House::order($caio, ['Bolinho de feijoada' => 1]);
        $water = House::orderForTable($session, ['Suco de laranja' => 1]);

        $this->move($food, 'kitchen', 1);
        $this->move($drinks, 'bar', 2);
        $this->move($water, 'bar', 3);

        return [$secret, $ana, $caio, $session];
    }

    private function move(Order $order, string $station, int $steps): void
    {
        $kitchen = app(KitchenService::class);
        $stationId = House::station($station)->id;
        $kitchen->start($order->id, $stationId);
        if ($steps > 1) {
            $kitchen->ready($order->id, $stationId);
        }
        if ($steps > 2) {
            $kitchen->deliver($order->id, 1);
        }
    }

    private function myCharge(): Payment
    {
        [, $ana] = $this->party();

        return House::pix($ana, PaymentTarget::stub($ana->id));
    }

    /**
     * @return array{path: string, cookie: ?string}
     */
    private function simulatorOf(Payment $payment): array
    {
        return ['path' => route('simulator.pix', (string) $payment->provider_charge_id, false), 'cookie' => null];
    }

    /**
     * @return array{path: string, cookie: ?string, table: string}
     */
    private function show(?string $secret): array
    {
        $name = (string) config('seatpay.guest_cookie');

        return [
            'path' => route('table.show', $this->table->qr_token, false),
            'cookie' => is_null($secret) ? null : Crypt::encryptString(CookieValuePrefix::create($name, Crypt::getKey()).$secret),
            'table' => $this->table->name,
        ];
    }
}
