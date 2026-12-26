<?php

declare(strict_types=1);

use App\Domain\StaffRoleEnum;
use App\Livewire\Auth\Login;
use App\Livewire\Cashier;
use App\Livewire\Floor;
use App\Livewire\Guest;
use App\Livewire\Manage;
use App\Livewire\Simulator\Pix;
use App\Livewire\Station;
use App\Models\DiningTable;
use App\Models\TableSession;
use App\Services\Closing\DayClosingService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Livewire\Component;
use Livewire\Livewire;
use Tests\Support\House;

const EVERYONE = ['public'];
const AT_THE_TABLE = ['guest'];
const ANY_STAFF = ['manager', 'waiter', 'cashier', 'station'];

/**
 * Toda rota do produto e quem entra nela. Rota nova sem linha aqui reprova.
 */
const ROUTE_AUDIENCES = [
    'home' => EVERYONE,
    'login' => EVERYONE,
    'design-system' => EVERYONE,
    'logout' => ANY_STAFF,
    'payments.webhook' => EVERYONE,
    'simulator.pix' => EVERYONE,
    'table.show' => EVERYONE,
    'table.receipt' => AT_THE_TABLE,
    'station.board' => ['station', 'manager'],
    'station.sold-out' => ['station', 'manager'],
    'floor.tables' => ['waiter', 'manager'],
    'floor.tables.show' => ['waiter', 'manager'],
    'floor.tables.order' => ['waiter', 'manager'],
    'cashier.sessions' => ['cashier', 'manager'],
    'cashier.sessions.show' => ['cashier', 'manager'],
    'cashier.closing' => ['cashier', 'manager'],
    'cashier.closing.export' => ['cashier', 'manager'],
    'manage.menu' => ['manager'],
    'manage.house' => ['manager'],
    'manage.qr-sheet' => ['manager'],
    'manage.reports' => ['manager'],
];

/**
 * Toda ação Livewire, com a rota da tela dela: o papel da rota vale também para a ação.
 */
const ACTIONS = [
    Login::class => ['login', ['enter' => []]],
    Pix::class => ['simulator.pix', ['approve' => [], 'decline' => []]],
    Guest\Tab::class => ['table.show', ['join' => [], 'claim' => [1, 0]]],
    Guest\Menu::class => ['table.show', ['add' => [1], 'changeQuantity' => [1, 2], 'remove' => [1], 'send' => []]],
    Guest\Stubs::class => ['table.show', [
        'payMine' => [100], 'payRest' => [100], 'payOwnerless' => [100], 'payShare' => [1, 100], 'split' => [],
        'undoSplit' => [1], 'cancelPayment' => [], 'checkPayment' => [],
    ]],
    Station\Board::class => ['station.board', ['lower' => [1], 'start' => [1], 'ready' => [1]]],
    Station\SoldOut::class => ['station.sold-out', ['markSoldOut' => [1], 'markAvailable' => [1]]],
    Floor\Tables::class => ['floor.tables', ['deliver' => [1, 1]]],
    Floor\TableDetail::class => ['floor.tables.show', [
        'open' => [], 'renewPin' => [1], 'removeGuest' => [1, 1], 'deliver' => [1, 1], 'cancelItem' => [1], 'close' => [1],
    ]],
    Floor\OrderEntry::class => ['floor.tables.order', ['add' => [1], 'changeQuantity' => [0, 2], 'remove' => [0], 'send' => []]],
    Cashier\Sessions::class => ['cashier.sessions', []],
    Cashier\SessionDetail::class => ['cashier.sessions.show', [
        'receiveTable' => ['cash', 100], 'receiveStub' => [0, 'cash', 100], 'receiveShare' => [1, 'cash', 100], 'refund' => [1],
        'cancelPayment' => [1], 'checkPayment' => [1], 'cancelItem' => [1], 'close' => [],
    ]],
    Cashier\DayClosing::class => ['cashier.closing', ['close' => [], 'reconcile' => []]],
    Manage\Menu::class => ['manage.menu', [
        'newCategory' => [], 'editCategory' => [1], 'saveCategory' => [], 'archiveCategory' => [], 'deleteCategory' => [],
        'newItem' => [1], 'editItem' => [1], 'addGroup' => [], 'removeGroup' => [0], 'addOption' => [0], 'removeOption' => [0, 0],
        'saveItem' => [], 'archiveItem' => [], 'restoreItem' => [], 'closeForm' => [],
    ]],
    Manage\House::class => ['manage.house', [
        'newTable' => [], 'editTable' => [1], 'saveTable' => [], 'renewQr' => [], 'archiveTable' => [], 'restoreTable' => [],
        'newStation' => [], 'editStation' => [1], 'saveStation' => [], 'deleteStation' => [],
        'newPerson' => [], 'editPerson' => [1], 'savePerson' => [], 'deactivatePerson' => [], 'activatePerson' => [], 'closeForm' => [],
    ]],
    Manage\QrSheet::class => ['manage.qr-sheet', []],
    Manage\Reports::class => ['manage.reports', ['more' => []]],
];

const FRAMEWORK_URIS = ['up', 'storage/{path}'];

/**
 * @return array<int, string>
 */
function productRoutes(): array
{
    $names = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! str_starts_with($route->uri(), 'livewire-') && ! in_array($route->uri(), FRAMEWORK_URIS, true)) {
            $names[] = $route->getName() ?? "(sem nome) {$route->uri()}";
        }
    }

    return $names;
}

/**
 * As ações que o navegador alcança: os métodos públicos escritos no componente ou nos traits dele.
 *
 * @return array<string, array<int, string>>
 */
function productActions(): array
{
    $actions = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Livewire'), FilesystemIterator::SKIP_DOTS)) as $file) {
        $class = 'App\\Livewire\\'.str_replace([app_path('Livewire').'/', '/', '.php'], ['', '\\', ''], (string) $file);
        if (! is_subclass_of($class, Component::class)) {
            continue;
        }
        $names = [];
        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (str_starts_with((string) $method->getFileName(), app_path()) && ! in_array($method->getName(), ['mount', 'render'], true)) {
                $names[] = $method->getName();
            }
        }
        sort($names);
        $actions[$class] = $names;
    }
    ksort($actions);

    return $actions;
}

function urlOf(string $route): string
{
    return route($route, match ($route) {
        'floor.tables.show', 'floor.tables.order' => ['diningTable' => House::table()->id],
        'cashier.sessions.show' => ['tableSession' => TableSession::query()->max('id')],
        'cashier.closing.export' => ['dayClosing' => DB::table('day_closings')->max('id')],
        default => [],
    });
}

/**
 * Chama a ação pela porta de verdade, com o retrato assinado que a tela de quem pode entregou. O estado do Livewire é
 * limpo antes, como em requisição nova: no mesmo processo ele lembraria que a rota já passou pelo middleware.
 *
 * @param  array<int, mixed>  $parameters
 */
function callAction(string $snapshot, string $action, array $parameters): TestResponse
{
    app('livewire')->flushState();

    return test()->withHeaders(['X-Livewire' => '1'])->postJson(Livewire::getUpdateUri(), [
        'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['method' => $action, 'params' => $parameters, 'path' => '']]]],
    ]);
}

function snapshotOf(string $component, string $html): string
{
    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);
    foreach ($matches[1] as $encoded) {
        $snapshot = html_entity_decode($encoded, ENT_QUOTES);
        if (app('livewire.factory')->resolveComponentClass(json_decode($snapshot, true, 512, JSON_THROW_ON_ERROR)['memo']['name']) === $component) {
            return $snapshot;
        }
    }
    throw new RuntimeException("{$component} is not on its page");
}

beforeEach(function (): void {
    House::build();
    House::receiveAll(2);
    app(DayClosingService::class)->close(House::staff(StaffRoleEnum::Cashier));
    $this->secret = House::secret(House::open(), 'Ana');
});

test('every product route has a line in the table', function (): void {
    expect(productRoutes())->toEqualCanonicalizing(array_keys(ROUTE_AUDIENCES));
});

test('every Livewire action has a line in the table', function (): void {
    $listed = [];
    foreach (ACTIONS as $class => [, $actions]) {
        $names = array_keys($actions);
        sort($names);
        $listed[$class] = $names;
    }
    ksort($listed);

    expect(productActions())->toBe($listed);
});

dataset('staff routes', array_keys(array_filter(ROUTE_AUDIENCES, fn (array $audience): bool => in_array('manager', $audience, true) && $audience !== ANY_STAFF)));

test('each staff route opens only for its roles', function (string $name): void {
    $url = urlOf($name);

    $this->get($url)->assertRedirect(route('login'));
    $this->withCookie('seatpay_guest', $this->secret)->get($url)->assertRedirect(route('login'));
    foreach (StaffRoleEnum::cases() as $role) {
        $this->actingAs(House::staff($role))->get($url)->assertStatus(in_array($role->value, ROUTE_AUDIENCES[$name], true) ? 200 : 403);
    }

    $manager = House::staff(StaffRoleEnum::Manager);
    $manager->update(['is_active' => false]);
    $this->actingAs($manager)->get($url)->assertForbidden();
})->with('staff routes');

dataset('staff screens', array_filter(array_map(
    fn (string $class): array => [$class],
    array_combine(array_keys(ACTIONS), array_keys(ACTIONS)),
), fn (array $row): bool => in_array('manager', ROUTE_AUDIENCES[ACTIONS[$row[0]][0]], true)));

test('each staff action refuses the guest and every other role, by the real door', function (string $component): void {
    [$route, $actions] = ACTIONS[$component];
    $audience = ROUTE_AUDIENCES[$route];
    $html = (string) $this->actingAs(House::staff(StaffRoleEnum::Manager))->get(urlOf($route))->assertOk()->getContent();
    $snapshot = snapshotOf($component, $html);

    foreach ([...$actions, '$refresh' => []] as $action => $parameters) {
        Auth::forgetGuards();
        $this->app['session']->flush();
        $this->withCookie('seatpay_guest', $this->secret);
        callAction($snapshot, $action, $parameters)->assertUnauthorized();
        foreach (StaffRoleEnum::cases() as $role) {
            $this->actingAs(House::staff($role));
            $status = callAction($snapshot, $action, $parameters)->getStatusCode();
            if (in_array($role->value, $audience, true)) {
                expect($status)->not->toBeIn([302, 401, 403, 419, 500], "{$component}::{$action} como {$role->value}");
            } else {
                expect($status)->toBe(403, "{$component}::{$action} como {$role->value}");
            }
        }
    }
})->with('staff screens');

test('without a device at the table, no guest action writes anything', function (string $component): void {
    $rows = fn (): array => array_map(fn (string $table): int => DB::table($table)->count(), ['guests', 'cart_lines', 'orders', 'order_items', 'payments', 'bill_splits']);
    $before = $rows();
    $parameters = ['qrToken' => DiningTable::query()->firstOrFail()->qr_token, ...($component === Guest\Menu::class ? ['canOrder' => true] : [])];

    foreach (ACTIONS[$component][1] as $action => $arguments) {
        Livewire::actingAs(House::staff(StaffRoleEnum::Manager))->test($component, $parameters)->call($action, ...$arguments);
    }

    expect($rows())->toBe($before);
})->with([Guest\Tab::class, Guest\Menu::class, Guest\Stubs::class]);

test('no staff screen is provisional', function (): void {
    foreach (ROUTE_AUDIENCES as $name => $audience) {
        if (in_array('manager', $audience, true) && $name !== 'logout') {
            $this->actingAs(House::staff(StaffRoleEnum::Manager))->get(urlOf($name))->assertOk()->assertDontSee('Em obra');
        }
    }
});
