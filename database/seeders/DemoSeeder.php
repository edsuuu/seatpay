<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\Station;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * A casa da demonstração: 2 estações, 5 categorias, 24 itens, 12 mesas e 5 pessoas. Tudo inventado.
 */
final class DemoSeeder extends Seeder
{
    private const array MENU = [
        ['kitchen', 'Petiscos', [
            'Bolinho de feijoada' => ['Seis unidades, com couve frita', 2800, []],
            'Batata frita' => ['Porção para dois', 2400, ['Por cima' => [0, 2, ['Queijo' => 500, 'Bacon' => 600]]]],
            'Pastel de queijo' => ['Quatro unidades, massa fina', 2200, []],
            'Torresmo de rolo' => ['Assado devagar, com limão', 3600, []],
            'Caldo de feijão' => ['Na caneca, com cheiro-verde', 1600, ['Acompanha' => [0, 2, ['Torrada' => 300, 'Pimenta da casa' => 0]]]],
            'Mandioca frita' => ['Com manteiga de garrafa', 2300, []],
        ]],
        ['kitchen', 'Pratos', [
            'Arroz de costela' => ['Costela desfiada e agrião', 4800, []],
            'Peixe na telha' => ['Com pirão e farofa de dendê', 5600, []],
            'Bife acebolado' => ['Arroz, feijão e ovo', 4200, ['Ponto' => [1, 1, ['Mal passado' => 0, 'Ao ponto' => 0, 'Bem passado' => 0]]]],
            'Nhoque de abóbora' => ['Manteiga, sálvia e queijo curado', 4400, []],
            'Moqueca de banana' => ['Banana-da-terra e leite de coco', 4600, []],
        ]],
        ['kitchen', 'Sanduíches', [
            'Sanduíche de pernil' => ['Pernil assado e molho da casa', 3200, ['Pão' => [1, 1, ['Francês' => 0, 'Ciabatta' => 300]], 'Extras' => [0, 2, ['Queijo' => 400, 'Cebola na chapa' => 200, 'Abacaxi' => 200]]]],
            'Sanduíche de carne louca' => ['Carne cozida por seis horas', 3000, ['Pão' => [1, 1, ['Francês' => 0, 'Ciabatta' => 300]]]],
            'Queijo quente' => ['Dois queijos e pão de forma', 1900, []],
            'Sanduíche de berinjela' => ['Berinjela na brasa e tomate', 2700, []],
        ]],
        ['bar', 'Bebidas', [
            'Chope' => ['Claro, tirado na hora', 1200, ['Tamanho' => [1, 1, ['300 ml' => 0, '500 ml' => 600]]]],
            'Caipirinha' => ['Cachaça e fruta da estação', 2200, ['Fruta' => [1, 1, ['Limão' => 0, 'Maracujá' => 200, 'Caju' => 300]]]],
            'Suco de laranja' => ['Copo de 400 ml', 1000, []],
            'Limonada com hortelã' => ['Copo de 400 ml', 1100, []],
            'Água com gás' => ['Garrafa de 500 ml', 700, []],
            'Café coado' => ['Na xícara', 600, []],
        ]],
        ['kitchen', 'Sobremesas', [
            'Pudim de leite' => ['Fatia com calda', 1500, []],
            'Goiabada com queijo' => ['Goiabada cascão e queijo meia cura', 1700, []],
            'Bolo de fubá' => ['Fatia morna', 1200, []],
        ]],
    ];

    public function run(): void
    {
        DatabaseSeeder::refuseProduction();

        $sample = new DatabaseSeeder;
        $stations = [
            'kitchen' => Station::query()->create(['name' => 'Cozinha', 'slug' => 'kitchen']),
            'bar' => Station::query()->create(['name' => 'Bar', 'slug' => 'bar']),
        ];
        $sample->people($stations['kitchen'], $stations['bar']);

        foreach (self::MENU as $index => [$slug, $name, $items]) {
            $category = MenuCategory::query()->create(['station_id' => $stations[$slug]->id, 'name' => $name, 'position' => $index + 1]);
            foreach ($items as $itemName => [$description, $priceCents, $groups]) {
                $item = $category->items()->create(['name' => $itemName, 'description' => $description, 'price_cents' => $priceCents]);
                foreach ($groups as $groupName => [$minimum, $maximum, $options]) {
                    $sample->group($item->id, $groupName, $minimum, $maximum, $options);
                }
            }
        }

        foreach (range(1, 12) as $number) {
            DiningTable::query()->create(['name' => "Mesa {$number}", 'qr_token' => Str::random(32)]);
        }
    }
}
