<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\StaffRoleEnum;
use App\Models\DiningTable;
use App\Models\Guest;
use App\Models\MenuItem;
use App\Models\Option;
use App\Models\Order;
use App\Models\Station;
use App\Models\TableSession;
use App\Models\User;
use App\Services\Cart\CartService;
use App\Services\Orders\OrderService;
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
}
