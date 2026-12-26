<?php

declare(strict_types=1);

use App\Domain\StaffRoleEnum;
use App\Livewire\Floor\TableDetail;
use App\Livewire\Guest\Menu as GuestMenu;
use App\Livewire\Manage\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Services\Menu\MenuService;
use Livewire\Livewire;
use Tests\Support\House;

beforeEach(function (): void {
    House::build();
    $this->actingAs(House::staff(StaffRoleEnum::Manager));
});

test('a category and an item with options reach the guest menu', function (): void {
    Livewire::test(Menu::class)
        ->call('newCategory')->set('name', 'Doces')->set('stationId', (string) House::station('kitchen')->id)->call('saveCategory')->assertHasNoErrors()
        ->call('newItem', MenuCategory::query()->where('name', 'Doces')->sole()->id)
        ->set('name', 'Pudim')->set('price', '15,5')
        ->call('addGroup')->set('groups.0.name', 'Calda')->set('groups.0.min', '1')
        ->set('groups.0.options.0.name', 'Caramelo')->call('addOption', 0)
        ->set('groups.0.options.1.name', 'Goiaba')->set('groups.0.options.1.price', '2')
        ->call('saveItem')->assertHasNoErrors()->assertSet('form', '');

    $category = app(MenuService::class)->categories()->last();
    $item = $category?->items->sole();
    expect([$category?->name, $category?->position, $item?->name, $item?->price_cents])->toBe(['Doces', 3, 'Pudim', 1550])
        ->and($item?->optionGroups->sole()->options->pluck('price_delta_cents', 'name')->all())->toBe(['Caramelo' => 0, 'Goiaba' => 200]);
});

test('a price that is zero, negative or not a number is refused', function (string $price): void {
    Livewire::test(Menu::class)
        ->call('editItem', House::item('Batata frita')->id)->set('price', $price)->call('saveItem')
        ->assertHasErrors('price');

    expect(House::item('Batata frita')->price_cents)->toBe(2400);
})->with(['0', '0,00', '-5', '', 'dez', '1.234', '12,345', '1e3', '999999']);

test('editing keeps, changes and removes groups and options', function (): void {
    $item = House::item('Sanduíche de pernil');

    Livewire::test(Menu::class)
        ->call('editItem', $item->id)
        ->assertSet('groups.1.name', 'Extras')
        ->set('groups.0.options.1.price', '3,50')
        ->call('removeOption', 1, 2)
        ->call('saveItem')->assertHasNoErrors()
        ->call('editItem', $item->id)->call('removeGroup', 1)->call('saveItem')->assertHasNoErrors();

    expect(Option::query()->where('name', 'Ciabatta')->sole()->price_delta_cents)->toBe(350)
        ->and(Option::query()->whereIn('name', ['Queijo', 'Cebola na chapa', 'Abacaxi'])->count())->toBe(0)
        ->and(OptionGroup::query()->where('menu_item_id', $item->id)->pluck('name')->all())->toBe(['Pão']);
});

test('a group nobody could fill is refused and nothing is saved', function (): void {
    Livewire::test(Menu::class)
        ->call('editItem', House::item('Chope')->id)
        ->set('name', 'Chope da casa')->set('groups.0.max', '3')->call('saveItem')
        ->assertSee('o máximo não passa do número de opções');

    expect(MenuItem::query()->where('name', 'Chope da casa')->exists())->toBeFalse();
});

test('ids of another item typed into the form never change that item', function (): void {
    $beerGroup = House::item('Chope')->optionGroups()->sole();

    Livewire::test(Menu::class)
        ->call('editItem', House::item('Batata frita')->id)
        ->set('groups', [['id' => $beerGroup->id, 'name' => 'Molho', 'min' => '0', 'max' => '1', 'options' => [['id' => $beerGroup->options()->firstOrFail()->id, 'name' => 'Alho', 'price' => '1,00']]]])
        ->call('saveItem')->assertHasNoErrors();

    expect($beerGroup->refresh()->name)->toBe('Tamanho')
        ->and($beerGroup->options()->pluck('name')->all())->toBe(['300 ml', '500 ml'])
        ->and(House::item('Batata frita')->optionGroups()->sole()->options()->sole()->name)->toBe('Alho');
});

test('an archived item leaves the menu and stays on the old tabs', function (): void {
    House::orderForTable(House::open(), ['Batata frita' => 1]);
    $fries = House::item('Batata frita');

    Livewire::test(Menu::class)->call('editItem', $fries->id)->call('archiveItem')->assertSee('arquivado');

    Livewire::test(GuestMenu::class, ['qrToken' => House::table()->qr_token, 'canOrder' => false])->assertDontSee('Batata frita');
    Livewire::test(TableDetail::class, ['tableId' => (string) House::table()->id])->assertSee('Batata frita')->assertSee('R$ 24,00');

    Livewire::test(Menu::class)->call('editItem', $fries->id)->call('restoreItem');
    expect($fries->refresh()->is_active)->toBeTrue();
});

test('a category is archived with its items and deleted only when empty', function (): void {
    $drinks = MenuCategory::query()->where('name', 'Para beber')->sole();
    $empty = MenuCategory::query()->create(['station_id' => $drinks->station_id, 'name' => 'Vinhos', 'position' => 9]);

    Livewire::test(Menu::class)
        ->call('editCategory', $drinks->id)->call('deleteCategory')->assertSee('Esta categoria tem itens')
        ->call('archiveCategory')
        ->call('editCategory', $empty->id)->call('deleteCategory');

    expect(app(MenuService::class)->categories()->pluck('name')->all())->toBe(['Para comer'])
        ->and(MenuCategory::query()->pluck('name')->all())->toBe(['Para comer', 'Para beber']);
});

test('an action only works on the form it belongs to', function (): void {
    $category = MenuCategory::query()->firstOrFail();

    Livewire::test(Menu::class)->call('editCategory', $category->id)->call('archiveItem')->assertStatus(422);
    expect(MenuItem::query()->where('is_active', false)->count())->toBe(0);
});
