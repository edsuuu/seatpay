<?php

declare(strict_types=1);

use App\Domain\StaffRoleEnum;
use App\Livewire\Manage\House as HouseScreen;
use App\Livewire\Manage\QrSheet;
use App\Models\DiningTable;
use App\Models\Station;
use App\Models\User;
use App\Services\Payments\QrCodeService;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Support\House;

beforeEach(function (): void {
    House::build();
    $this->manager = House::staff(StaffRoleEnum::Manager);
    $this->actingAs($this->manager);
});

test('a table is created, renamed and archived', function (): void {
    $screen = Livewire::test(HouseScreen::class)
        ->call('newTable')->set('name', 'Mesa 1')->call('saveTable')->assertHasErrors('name')->assertSee('Já existe uma mesa')
        ->set('name', 'Balcão')->call('saveTable')->assertHasNoErrors()->assertSee('Balcão');
    $counter = DiningTable::query()->where('name', 'Balcão')->sole();
    expect($counter->qr_token)->toHaveLength(32);

    $screen->call('editTable', $counter->id)->set('name', 'Balcão da rua')->call('saveTable')
        ->call('editTable', $counter->id)->call('archiveTable');
    $this->get(route('table.show', $counter->qr_token))->assertNotFound();

    $screen->call('editTable', $counter->id)->call('restoreTable');
    $this->get(route('table.show', $counter->qr_token))->assertOk();
});

test('a changed QR kills the old address, but never under who is at the table', function (): void {
    $table = House::table();
    $oldToken = $table->qr_token;
    Livewire::test(HouseScreen::class)->call('editTable', $table->id)->call('renewQr')->assertSet('form', '');

    $this->get(route('table.show', $oldToken))->assertNotFound();
    $this->get(route('table.show', $table->refresh()->qr_token))->assertOk();

    House::open();
    Livewire::test(HouseScreen::class)->call('editTable', $table->id)
        ->call('renewQr')->assertSee('está com comanda aberta')
        ->call('archiveTable')->assertSee('está com comanda aberta');
    expect($table->refresh()->only('qr_token', 'is_active'))->toBe(['qr_token' => $table->qr_token, 'is_active' => true]);
});

test('each label carries the QR of its own table, module by module, and the written address', function (): void {
    House::table(3)->update(['is_active' => false]);
    $html = Livewire::test(QrSheet::class)->assertDontSee('Mesa 3')->html();
    preg_match_all('/<svg.*?<\/svg>/s', $html, $drawn);
    $tables = DiningTable::query()->where('is_active', true)->orderBy('id')->get();

    expect($drawn[0])->toHaveCount(2);
    foreach ($tables as $index => $table) {
        $address = route('table.show', $table->qr_token);
        expect($drawn[0][$index])->toBe(mb_trim(app(QrCodeService::class)->svg($address)))
            ->and($html)->toContain($address);
    }
    expect($drawn[0][0])->not->toBe($drawn[0][1]);
});

test('a person is created, changes post, gets a new password and is disabled', function (): void {
    $screen = Livewire::test(HouseScreen::class)
        ->call('newPerson')->set('name', 'Teca')->set('email', 'teca@seatpay.test')->set('role', 'station')->set('password', 'curta')
        ->call('savePerson')->assertHasErrors(['stationId', 'password'])
        ->set('stationId', (string) House::station('bar')->id)->set('password', 'uma senha comprida')
        ->call('savePerson')->assertHasNoErrors()->assertSet('password', '');
    $teca = User::query()->where('email', 'teca@seatpay.test')->sole();
    expect([$teca->role, $teca->station_id])->toBe([StaffRoleEnum::Station, House::station('bar')->id]);

    $screen->call('editPerson', $teca->id)->assertSet('password', '')->set('role', 'waiter')->call('savePerson')->assertHasNoErrors();
    expect([$teca->refresh()->role, $teca->station_id])->toBe([StaffRoleEnum::Waiter, null])
        ->and(Hash::check('uma senha comprida', $teca->password))->toBeTrue();

    $screen->call('editPerson', $teca->id)->set('password', 'outra senha comprida')->call('savePerson')
        ->call('editPerson', $teca->id)->call('deactivatePerson')->assertSee('desativada');
    expect(Hash::check('outra senha comprida', $teca->refresh()->password))->toBeTrue();
    $this->actingAs($teca)->get(route('floor.tables'))->assertForbidden();
});

test('the manager does not lock the house out', function (): void {
    Livewire::test(HouseScreen::class)
        ->call('editPerson', $this->manager->id)->call('deactivatePerson')->assertSee('Você não pode desativar a si mesmo')
        ->set('role', 'waiter')->call('savePerson')->assertSee('Você não pode tirar a si mesmo da gerência');

    expect($this->manager->refresh()->only('role', 'is_active'))->toBe(['role' => StaffRoleEnum::Manager, 'is_active' => true]);
});

test('a repeated e-mail or an invented post is refused', function (): void {
    Livewire::test(HouseScreen::class)
        ->call('newPerson')->set('name', 'Teca')->set('email', 'caixa@seatpay.test')->set('role', 'owner')->set('password', 'uma senha comprida')
        ->call('savePerson')->assertHasErrors(['email', 'role']);
});

test('a station in use is not deleted, a fresh one is', function (): void {
    $screen = Livewire::test(HouseScreen::class)
        ->call('newStation')->set('name', 'Forno a Lenha')->call('saveStation')
        ->call('editStation', House::station('bar')->id)->call('deleteStation')->assertSee('Esta estação tem');
    $oven = House::station('forno-a-lenha');
    $screen->call('editStation', $oven->id)->set('name', 'Forno')->call('saveStation')
        ->call('editStation', $oven->id)->call('deleteStation');

    expect(Station::query()->orderBy('id')->pluck('slug')->all())->toBe(['kitchen', 'bar']);
});
