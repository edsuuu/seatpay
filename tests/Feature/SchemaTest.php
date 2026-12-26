<?php

declare(strict_types=1);

use App\Domain\ItemStatusEnum;
use App\Domain\StaffRoleEnum;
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
        DB::transaction($write);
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
    DB::table('bill_splits')->insert(['table_session_id' => $session->id, 'parts' => 2, 'amount_cents' => 2]);
    DB::table('bill_shares')->insert(['bill_split_id' => DB::table('bill_splits')->value('id'), 'amount_cents' => 1]);
    DB::table('day_closings')->insert(['user_id' => House::staff(StaffRoleEnum::Cashier)->id]);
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
    'split in one part' => ['bill_splits', ['parts' => 1]],
    'split in 21 parts' => ['bill_splits', ['parts' => 21]],
    'split of zero' => ['bill_splits', ['amount_cents' => 0]],
    'share of zero' => ['bill_shares', ['amount_cents' => 0]],
    'closing that does not add up' => ['day_closings', ['total_cents' => 1]],
    'closing with negative refunds' => ['day_closings', ['refunded_cents' => -1]],
    'refund date without a refund' => ['payments', ['refunded_at' => '2026-12-25 20:00:00']],
]);

test('the same rules hold on insert', function (): void {
    $categoryId = House::item('Batata frita')->menu_category_id;

    expect(refusal(fn () => DB::table('menu_items')->insert(['menu_category_id' => $categoryId, 'name' => 'Água', 'price_cents' => 0])))
        ->toMatch('/check constraint/i');
});

test('an open session cannot hold another table', function (): void {
    expect(refusal(fn () => DB::table('table_sessions')->update(['open_table_id' => House::table(2)->id])))->toMatch('/check constraint/i');
});

test('a unit is in a split or in a payment, never in both', function (): void {
    $splitId = DB::table('bill_splits')->value('id');
    $paymentId = DB::table('payments')->value('id');

    expect(refusal(fn () => DB::table('order_items')->update(['bill_split_id' => $splitId, 'payment_id' => $paymentId])))->toMatch('/check constraint/i')
        ->and(refusal(fn () => DB::table('order_items')->update(['bill_split_id' => $splitId])))->toBe('accepted');
});

test('an open session is never inside a closing', function (): void {
    expect(refusal(fn () => DB::table('table_sessions')->update(['day_closing_id' => DB::table('day_closings')->value('id')])))->toMatch('/check constraint/i');
});

test('nothing in use by a payment, a split or a closing can be deleted', function (string $table): void {
    DB::table('order_items')->update(['bill_split_id' => DB::table('bill_splits')->value('id')]);
    DB::table('bill_shares')->update(['payment_id' => DB::table('payments')->value('id')]);
    DB::table('table_sessions')->update(['status' => 'closed', 'open_table_id' => null, 'day_closing_id' => DB::table('day_closings')->value('id')]);

    expect(refusal(fn () => DB::table($table)->delete()))->toMatch('/foreign key/i');
})->with(['bill_splits', 'payments', 'day_closings']);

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

    expect($moneyColumns)->toBe(14);
});

test('a unit starts as received', function (): void {
    expect(DB::table('order_items')->value('status'))->toBe(ItemStatusEnum::Received->value);
});
