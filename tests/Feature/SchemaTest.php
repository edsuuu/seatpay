<?php

declare(strict_types=1);

use App\Domain\ItemStatusEnum;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\House;

/*
 * Cada banco escreve a recusa do seu jeito; o que os três têm em comum é o nome da regra.
 */
function refusal(Closure $write): string
{
    try {
        $write();
    } catch (QueryException $exception) {
        return $exception->getMessage();
    }

    return 'accepted';
}

beforeEach(function (): void {
    House::build();
    $session = House::open();
    $guest = House::guest($session, 'Ana');
    House::order($guest, ['Batata frita' => 1]);
    DB::table('cart_lines')->insert(['guest_id' => $guest->id, 'menu_item_id' => House::item('Batata frita')->id, 'option_ids' => '[]', 'quantity' => 1]);
    DB::table('payments')->insert([
        'table_session_id' => $session->id, 'method' => 'pix', 'amount_cents' => 1, 'status' => 'declined',
        'client_token' => 'a', 'request_hash' => 'a', 'reference' => 'a',
    ]);
    DB::table('fake_charges')->insert(['id' => 'a', 'reference' => 'a', 'amount_cents' => 1, 'status' => 'pending', 'expires_at' => now()]);
});

test('the database refuses what the rules forbid', function (string $table, array $values): void {
    expect(refusal(fn () => DB::table($table)->limit(1)->update($values)))->toMatch('/check constraint/i');
})->with([
    'item with price zero' => ['menu_items', ['price_cents' => 0]],
    'item with negative price' => ['menu_items', ['price_cents' => -1]],
    'option that lowers the price' => ['options', ['price_delta_cents' => -1]],
    'unit with price zero' => ['order_items', ['price_cents' => 0]],
    'cart line without quantity' => ['cart_lines', ['quantity' => 0]],
    'payment of zero' => ['payments', ['amount_cents' => 0]],
    'charge of zero' => ['fake_charges', ['amount_cents' => 0]],
    'closed session holding the table' => ['table_sessions', ['status' => 'closed']],
    'open session without the table' => ['table_sessions', ['open_table_id' => null]],
    'negative total' => ['table_sessions', ['total_cents' => -1]],
    'negative paid' => ['table_sessions', ['paid_cents' => -1]],
]);

test('the same rules hold on insert', function (): void {
    $categoryId = House::item('Batata frita')->menu_category_id;

    expect(refusal(fn () => DB::table('menu_items')->insert(['menu_category_id' => $categoryId, 'name' => 'Água', 'price_cents' => 0])))
        ->toMatch('/check constraint/i');
});

test('an open session cannot hold another table', function (): void {
    expect(refusal(fn () => DB::table('table_sessions')->update(['open_table_id' => House::table(2)->id])))->toMatch('/check constraint/i');
});

test('money columns are whole numbers', function (): void {
    $moneyColumns = 0;
    foreach (Schema::getTableListing(schemaQualified: false) as $table) {
        foreach (Schema::getColumns($table) as $column) {
            expect($column['type_name'])->not->toBeIn(['float', 'double', 'real', 'decimal', 'numeric'], "{$table}.{$column['name']}");
            if (str_ends_with($column['name'], '_cents')) {
                $moneyColumns++;
                expect($column['type_name'])->toBeIn(['integer', 'int4', 'int'], "{$table}.{$column['name']}");
            }
        }
    }

    expect($moneyColumns)->toBe(7);
});

test('a unit starts as received', function (): void {
    expect(DB::table('order_items')->value('status'))->toBe(ItemStatusEnum::Received->value);
});
