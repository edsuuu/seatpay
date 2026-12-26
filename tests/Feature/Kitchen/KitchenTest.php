<?php

declare(strict_types=1);

use App\Domain\ItemStatusEnum;
use App\Domain\StaffRoleEnum;
use App\Livewire\Floor\Tables;
use App\Livewire\Station\Board;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\Kitchen\KitchenService;
use Livewire\Livewire;
use Tests\Support\House;

beforeEach(function (): void {
    House::build();
    $this->order = House::order(House::guest(House::open(), 'Ana'), ['Batata frita' => 2, 'Caipirinha' => 1]);
    $this->kitchenUser = User::query()->where('email', 'cozinha@seatpay.test')->sole();
    $this->barUser = User::query()->where('email', 'bar@seatpay.test')->sole();
});

test('each station sees only its own lines', function (): void {
    Livewire::actingAs($this->kitchenUser)->test(Board::class)->assertSee('2× Batata frita')->assertSee('Mesa 1')->assertSee('Ana')->assertDontSee('Caipirinha');
    Livewire::actingAs($this->barUser)->test(Board::class)->assertSee('1× Caipirinha')->assertDontSee('Batata frita');
});

test('the manager picks the station by the address', function (): void {
    Livewire::withQueryParams(['estacao' => 'bar'])->actingAs(House::staff(StaffRoleEnum::Manager))->test(Board::class)->assertSee('Caipirinha');
});

test('start and ready change the status only once', function (): void {
    $kitchen = app(KitchenService::class);
    $stationId = House::station('kitchen')->id;

    expect($kitchen->ready($this->order->id, $stationId))->toBeFalse()
        ->and($kitchen->start($this->order->id, $stationId))->toBeTrue()
        ->and($kitchen->start($this->order->id, $stationId))->toBeFalse()
        ->and($kitchen->ready($this->order->id, $stationId))->toBeTrue()
        ->and($kitchen->ready($this->order->id, $stationId))->toBeFalse()
        ->and($kitchen->deliver($this->order->id, 1))->toBeTrue()
        ->and($kitchen->deliver($this->order->id, 1))->toBeFalse()
        ->and($kitchen->deliver($this->order->id, 2))->toBeFalse();
});

test('a station does not move another station', function (): void {
    Livewire::actingAs($this->barUser)->test(Board::class)->call('start', $this->order->id);

    expect(OrderItem::query()->where('station_id', House::station('kitchen')->id)->distinct()->pluck('status')->all())->toBe([ItemStatusEnum::Received])
        ->and(OrderItem::query()->where('station_id', House::station('bar')->id)->value('status'))->toBe(ItemStatusEnum::Preparing);
});

test('what is ready shows up for the waiter, who marks it as delivered', function (): void {
    $kitchen = app(KitchenService::class);
    $kitchen->start($this->order->id, House::station('bar')->id);
    $kitchen->ready($this->order->id, House::station('bar')->id);

    Livewire::actingAs(House::staff(StaffRoleEnum::Waiter))->test(Tables::class)
        ->assertSee('1× Caipirinha')
        ->call('deliver', $this->order->id, 2)
        ->assertDontSee('Caipirinha');
});

test('a station marks as sold out only what it makes', function (): void {
    $kitchen = app(KitchenService::class);
    $bar = House::station('bar');
    $fries = House::item('Batata frita');
    House::item('Caipirinha')->update(['station_id' => House::station('kitchen')->id]);

    expect($kitchen->setAvailability($fries->id, $bar->id, false))->toBeFalse()
        ->and($kitchen->setAvailability(House::item('Caipirinha')->id, $bar->id, false))->toBeFalse()
        ->and(House::item('Caipirinha')->is_available)->toBeTrue()
        ->and($kitchen->setAvailability($fries->id, House::station('kitchen')->id, false))->toBeTrue()
        ->and($kitchen->setAvailability($fries->id, House::station('kitchen')->id, false))->toBeFalse()
        ->and($fries->refresh()->is_available)->toBeFalse()
        ->and($kitchen->setAvailability($fries->id, House::station('kitchen')->id, true))->toBeTrue();
});
