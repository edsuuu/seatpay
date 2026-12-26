<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\BillSummary;
use App\Domain\PaymentMethodEnum;
use App\Domain\PaymentTarget;
use App\Domain\PaymentTargetEnum;
use App\Domain\StaffRoleEnum;
use App\Gateways\Payments\FakeGateway;
use App\Gateways\Payments\FakeModeEnum;
use App\Models\BillShare;
use App\Models\DiningTable;
use App\Models\Guest;
use App\Models\MenuItem;
use App\Models\Option;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Station;
use App\Models\TableSession;
use App\Models\User;
use App\Services\Bill\BillService;
use App\Services\Cart\CartService;
use App\Services\Orders\OrderService;
use App\Services\Payments\PaymentService;
use App\Services\Tables\TableSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;

/**
 * A casa do seed, com os atalhos que os testes repetem.
 */
final class House
{
    public static function build(): void
    {
        app(DatabaseSeeder::class)->run();
    }

    public static function table(int $number = 1): DiningTable
    {
        return DiningTable::query()->where('name', "Mesa {$number}")->sole();
    }

    public static function staff(StaffRoleEnum $role): User
    {
        return User::query()->where('role', $role)->firstOrFail();
    }

    public static function station(string $slug): Station
    {
        return Station::query()->where('slug', $slug)->sole();
    }

    public static function item(string $name): MenuItem
    {
        return MenuItem::query()->where('name', $name)->sole();
    }

    public static function option(string $name): int
    {
        return Option::query()->where('name', $name)->sole()->id;
    }

    public static function open(int $number = 1): TableSession
    {
        return app(TableSessionService::class)->open(self::table($number)->id, self::staff(StaffRoleEnum::Waiter));
    }

    public static function secret(TableSession $session, string $nickname): string
    {
        return app(TableSessionService::class)->join($session->diningTable, $session->pin, $nickname);
    }

    public static function guest(TableSession $session, string $nickname): Guest
    {
        return self::guestOf(self::secret($session, $nickname));
    }

    public static function guestOf(string $secret): Guest
    {
        return Guest::query()->where('token_hash', hash('sha256', $secret))->sole();
    }

    /**
     * @param  array<string, int>  $quantities  nome do item sem opção obrigatória => quantidade
     */
    public static function order(Guest $guest, array $quantities, ?string $clientToken = null): Order
    {
        foreach ($quantities as $name => $quantity) {
            app(CartService::class)->add($guest, self::item($name)->id, [], '', $quantity);
        }

        return app(OrderService::class)->place($guest, $clientToken ?? Str::random(40));
    }

    /**
     * Pedido lançado pelo garçom: as unidades nascem sem dono.
     *
     * @param  array<string, int>  $quantities
     */
    public static function orderForTable(TableSession $session, array $quantities, ?string $clientToken = null): Order
    {
        $lines = [];
        foreach ($quantities as $name => $quantity) {
            $lines[] = ['menu_item_id' => self::item($name)->id, 'option_ids' => [], 'note' => '', 'quantity' => $quantity];
        }

        return app(OrderService::class)->placeForTable($session->id, self::staff(StaffRoleEnum::Waiter), $lines, $clientToken ?? Str::random(40));
    }

    public static function bill(TableSession $session): BillSummary
    {
        return app(BillService::class)->summary($session);
    }

    /**
     * Inicia um Pix vendo o valor certo.
     */
    public static function pix(Guest $guest, ?PaymentTarget $target = null): Payment
    {
        $target ??= PaymentTarget::table();
        $session = $guest->tableSession;

        return app(PaymentService::class)->start($guest, $target, Str::random(40), self::cents($session, $target));
    }

    public static function receive(TableSession $session, ?PaymentTarget $target = null, PaymentMethodEnum $method = PaymentMethodEnum::Cash): Payment
    {
        $target ??= PaymentTarget::table();

        return app(PaymentService::class)->receive(
            $session->id, self::staff(StaffRoleEnum::Cashier), $target, $method, Str::random(40), self::cents($session, $target),
        );
    }

    /**
     * Uma mesa que abriu, consumiu uma caipirinha, pagou no caixa e fechou.
     */
    public static function receiveAll(int $table): TableSession
    {
        $session = self::open($table);
        self::orderForTable($session, ['Caipirinha' => 1]);
        self::receive($session);

        return $session->refresh();
    }

    /**
     * O cliente paga no banco dele e o provedor avisa a casa.
     */
    public static function approve(Payment $payment): Payment
    {
        app(FakeGateway::class)->approve((string) $payment->provider_charge_id);

        return $payment->refresh();
    }

    public static function provider(?FakeModeEnum $mode): void
    {
        config(['seatpay.payment.fake_mode' => $mode?->value]);
    }

    private static function cents(TableSession $session, PaymentTarget $target): int
    {
        return match ($target->type) {
            PaymentTargetEnum::Table => self::bill($session)->dueCents,
            PaymentTargetEnum::Stub => self::bill($session)->stubs[$target->id ?? 0] ?? 0,
            PaymentTargetEnum::Share => (int) BillShare::query()->whereKey($target->id)->value('amount_cents'),
        };
    }
}
