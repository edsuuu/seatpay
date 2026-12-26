<?php

declare(strict_types=1);

use App\Domain\StaffRoleEnum;
use App\Livewire\Auth\Login;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Support\House;

beforeEach(fn () => House::build());

dataset('staff routes', [
    'station.board' => ['station.board', ['station', 'manager']],
    'station.sold-out' => ['station.sold-out', ['station', 'manager']],
    'floor.tables' => ['floor.tables', ['waiter', 'manager']],
    'floor.tables.show' => ['floor.tables.show', ['waiter', 'manager'], ['diningTable' => 1]],
    'floor.tables.order' => ['floor.tables.order', ['waiter', 'manager'], ['diningTable' => 1]],
    'cashier.sessions' => ['cashier.sessions', ['cashier', 'manager']],
    'cashier.sessions.show' => ['cashier.sessions.show', ['cashier', 'manager'], ['tableSession' => 1]],
    'cashier.closing' => ['cashier.closing', ['cashier', 'manager']],
    'cashier.closing.export' => ['cashier.closing.export', ['cashier', 'manager'], ['dayClosing' => 1]],
    'manage.menu' => ['manage.menu', ['manager']],
    'manage.house' => ['manage.house', ['manager']],
    'manage.qr-sheet' => ['manage.qr-sheet', ['manager']],
    'manage.reports' => ['manage.reports', ['manager']],
]);

test('each staff route opens only for its roles', function (string $name, array $roles, array $parameters = []): void {
    $url = route($name, $parameters);

    $this->get($url)->assertRedirect(route('login'));
    foreach (StaffRoleEnum::cases() as $role) {
        $this->actingAs(House::staff($role))->get($url)->assertStatus(in_array($role->value, $roles, true) ? 200 : 403);
    }

    $manager = House::staff(StaffRoleEnum::Manager);
    $manager->update(['is_active' => false]);
    $this->actingAs($manager)->get($url)->assertForbidden();
})->with('staff routes');

test('every product route has a name', function (): void {
    $unnamed = collect(Route::getRoutes()->getRoutes())
        ->reject(fn (RouteDefinition $route): bool => str_starts_with($route->uri(), 'livewire-') || in_array($route->uri(), ['up', 'storage/{path}'], true))
        ->filter(fn (RouteDefinition $route): bool => is_null($route->getName()))
        ->map(fn (RouteDefinition $route): string => $route->uri());

    expect($unnamed->all())->toBe([]);
});

test('the receipt belongs to who was at the table', function (): void {
    $table = House::table();
    $url = route('table.receipt', $table->qr_token);
    $secret = House::secret(House::open(), 'Ana');

    $this->get($url)->assertRedirect(route('table.show', $table->qr_token));
    $this->withCookie('seatpay_guest', $secret)->get($url)->assertOk();
    $this->withCookie('seatpay_guest', $secret)->get(route('table.receipt', House::table(2)->qr_token))->assertRedirect();
});

test('public pages open and carry the security headers', function (): void {
    foreach ([route('login'), route('table.show', House::table()->qr_token), route('design-system')] as $url) {
        $response = $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $policy = (string) $response->headers->get('Content-Security-Policy');
        expect($policy)->toContain("script-src 'self' 'nonce-")->not->toContain('unsafe');
    }

    $this->get(route('table.show', str_repeat('a', 32)))->assertNotFound();
});

test('each person lands on their own post after signing in', function (string $email, string $route): void {
    Livewire::test(Login::class)->set('email', $email)->set('password', DatabaseSeeder::PASSWORD)->call('enter')->assertRedirect(route($route));

    expect(Auth::check())->toBeTrue();
})->with([
    ['gerente@seatpay.test', 'manage.menu'],
    ['garcom@seatpay.test', 'floor.tables'],
    ['caixa@seatpay.test', 'cashier.sessions'],
    ['bar@seatpay.test', 'station.board'],
]);

test('wrong password, disabled person and too many attempts stay out', function (): void {
    $attempt = fn (string $password) => Livewire::test(Login::class)->set('email', 'garcom@seatpay.test')->set('password', $password)->call('enter');

    $attempt('errada')->assertSee('não conferem');
    House::staff(StaffRoleEnum::Waiter)->update(['is_active' => false]);
    $attempt(DatabaseSeeder::PASSWORD)->assertSee('não conferem');
    foreach (range(1, 3) as $time) {
        $attempt('errada');
    }
    House::staff(StaffRoleEnum::Waiter)->update(['is_active' => true]);
    $attempt(DatabaseSeeder::PASSWORD)->assertSee('Muitas tentativas');

    expect(Auth::check())->toBeFalse();
});

test('the command creates a manager with a typed password', function (): void {
    $this->artisan('seatpay:create-manager', ['name' => 'Rute', 'email' => 'rute@seatpay.test'])
        ->expectsQuestion('Senha (12 caracteres ou mais)', 'curta')
        ->assertFailed();
    $this->artisan('seatpay:create-manager', ['name' => 'Rute', 'email' => 'rute@seatpay.test'])
        ->expectsQuestion('Senha (12 caracteres ou mais)', 'uma senha comprida')
        ->assertSuccessful();

    $manager = User::query()->where('email', 'rute@seatpay.test')->sole();
    expect($manager->role)->toBe(StaffRoleEnum::Manager)
        ->and(Hash::check('uma senha comprida', $manager->password))->toBeTrue();
});
