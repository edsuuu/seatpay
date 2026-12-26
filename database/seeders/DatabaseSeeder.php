<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\StaffRoleEnum;
use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Station;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Uma casa pequena e inventada, para estudo e teste.
 */
final class DatabaseSeeder extends Seeder
{
    public const string PASSWORD = 'boteco-de-teste';

    /**
     * A senha de exemplo é pública, então a casa de exemplo nunca nasce em produção.
     */
    public function run(): void
    {
        self::refuseProduction();

        $kitchen = Station::query()->create(['name' => 'Cozinha', 'slug' => 'kitchen']);
        $bar = Station::query()->create(['name' => 'Bar', 'slug' => 'bar']);

        $this->people($kitchen, $bar);
        $this->food($kitchen);
        $this->drinks($bar);

        foreach (['Mesa 1', 'Mesa 2', 'Mesa 3'] as $name) {
            DiningTable::query()->create(['name' => $name, 'qr_token' => Str::random(32)]);
        }
    }

    /**
     * @throws RuntimeException
     */
    public static function refuseProduction(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('sample data has a public password; use seatpay:create-manager in production');
        }
    }

    public function people(Station $kitchen, Station $bar): void
    {
        $people = [
            ['Marta', 'gerente@seatpay.test', StaffRoleEnum::Manager, null],
            ['Davi', 'garcom@seatpay.test', StaffRoleEnum::Waiter, null],
            ['Lia', 'caixa@seatpay.test', StaffRoleEnum::Cashier, null],
            ['Ciro', 'cozinha@seatpay.test', StaffRoleEnum::Station, $kitchen->id],
            ['Nina', 'bar@seatpay.test', StaffRoleEnum::Station, $bar->id],
        ];
        foreach ($people as [$name, $email, $role, $stationId]) {
            User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => self::PASSWORD,
                'role' => $role,
                'station_id' => $stationId,
            ]);
        }
    }

    private function food(Station $kitchen): void
    {
        $category = MenuCategory::query()->create(['station_id' => $kitchen->id, 'name' => 'Para comer', 'position' => 1]);
        $category->items()->create(['name' => 'Bolinho de feijoada', 'description' => 'Seis unidades, com couve frita', 'price_cents' => 2800]);
        $category->items()->create(['name' => 'Batata frita', 'description' => 'Porção para dois', 'price_cents' => 2400]);
        $sandwich = $category->items()->create(['name' => 'Sanduíche de pernil', 'description' => 'Pernil assado e molho da casa', 'price_cents' => 3200]);

        $this->group($sandwich->id, 'Pão', 1, 1, ['Francês' => 0, 'Ciabatta' => 300]);
        $this->group($sandwich->id, 'Extras', 0, 2, ['Queijo' => 400, 'Cebola na chapa' => 200, 'Abacaxi' => 200]);
    }

    private function drinks(Station $bar): void
    {
        $category = MenuCategory::query()->create(['station_id' => $bar->id, 'name' => 'Para beber', 'position' => 2]);
        $category->items()->create(['name' => 'Suco de laranja', 'description' => 'Copo de 400 ml', 'price_cents' => 1000]);
        $category->items()->create(['name' => 'Caipirinha', 'description' => 'Limão e cachaça', 'price_cents' => 2200]);
        $beer = $category->items()->create(['name' => 'Chope', 'description' => 'Claro, tirado na hora', 'price_cents' => 1200]);

        $this->group($beer->id, 'Tamanho', 1, 1, ['300 ml' => 0, '500 ml' => 600]);
    }

    /**
     * @param  array<string, int>  $options  nome => acréscimo em centavos
     */
    public function group(int $menuItemId, string $name, int $minimum, int $maximum, array $options): void
    {
        $group = OptionGroup::query()->create([
            'menu_item_id' => $menuItemId,
            'name' => $name,
            'min_select' => $minimum,
            'max_select' => $maximum,
        ]);
        foreach ($options as $optionName => $priceDeltaCents) {
            Option::query()->create(['option_group_id' => $group->id, 'name' => $optionName, 'price_delta_cents' => $priceDeltaCents]);
        }
    }
}
