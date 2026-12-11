<?php

declare(strict_types=1);

use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\TransactionCode;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\PropertyTestHelper;

function checkFails(string $table, array $row): void
{
    expect(fn () => DB::transaction(fn () => DB::table($table)->insert($row)))
        ->toThrow(QueryException::class);
}

test('transaction code constraints refuse bad rows', function () {
    $property = PropertyTestHelper::createProperty();
    $base = [
        'property_id' => $property->id,
        'system_key' => null,
        'code' => 'GOOD',
        'name' => 'Good',
        'kind' => 'charge',
        'category' => 'other',
        'is_system' => false,
        'active' => true,
    ];

    checkFails('transaction_codes', [...$base, 'code' => 'lower', 'name' => 'Lower']);
    checkFails('transaction_codes', [...$base, 'name' => ' Good ']);
    checkFails('transaction_codes', [...$base, 'kind' => 'refund']);
    checkFails('transaction_codes', [...$base, 'category' => 'facility']);
    checkFails('transaction_codes', [...$base, 'is_system' => true]);
    checkFails('transaction_codes', [...$base, 'system_key' => 'room_revenue']);
    checkFails('transaction_codes', [...$base, 'code' => str_repeat('A', 21)]);
    checkFails('transaction_codes', [...$base, 'code' => 'TAX_'.str_repeat('A', 50).'X']);

    DB::table('transaction_codes')->insert([...$base, 'code' => 'TAX_'.str_repeat('A', 50)]);
    expect(DB::table('transaction_codes')->where('code', 'like', 'TAX_%')->exists())->toBeTrue();
});

test('a used code cannot be deleted, and duplicates are stopped by the database', function () {
    $property = PropertyTestHelper::createProperty();
    $item = ChargeItem::factory()->create(['property_id' => $property->id]);

    expect(fn () => DB::transaction(fn () => DB::table('transaction_codes')->where('id', $item->transaction_code_id)->delete()))
        ->toThrow(QueryException::class);

    TransactionCode::factory()->create(['property_id' => $property->id, 'name' => 'Taken', 'code' => 'TAKEN']);
    checkFails('transaction_codes', [
        'property_id' => $property->id,
        'system_key' => null,
        'code' => 'TAKEN',
        'name' => 'Other',
        'kind' => 'charge',
        'category' => 'other',
        'is_system' => false,
        'active' => true,
    ]);
});

test('charge item constraints refuse bad rows', function () {
    $property = PropertyTestHelper::createProperty();
    $code = TransactionCode::factory()->create(['property_id' => $property->id]);
    $base = [
        'property_id' => $property->id,
        'transaction_code_id' => $code->id,
        'name' => 'Item',
        'default_amount' => null,
        'charging_unit' => 'per_item',
        'allow_override' => true,
        'auto_add' => false,
        'auto_add_channels' => false,
        'position' => 1,
        'active' => true,
    ];

    checkFails('charge_items', [...$base, 'name' => ' Item ']);
    checkFails('charge_items', [...$base, 'charging_unit' => 'per_hour']);
    checkFails('charge_items', [...$base, 'default_amount' => 0]);
    checkFails('charge_items', [...$base, 'default_amount' => -1]);
    checkFails('charge_items', [...$base, 'auto_add' => true]);
    checkFails('charge_items', [...$base, 'auto_add_channels' => true]);

    DB::table('charge_items')->insert($base);
    $secondCode = TransactionCode::factory()->create(['property_id' => $property->id]);
    checkFails('charge_items', [...$base, 'transaction_code_id' => $secondCode->id, 'name' => 'item']);
});

test('child price constraints refuse bad rows', function () {
    $property = PropertyTestHelper::createProperty();
    $item = ChargeItem::factory()->create(['property_id' => $property->id]);
    $group = $property->ageGroups()->firstOrFail();
    $base = [
        'charge_item_id' => $item->id,
        'property_age_group_id' => $group->id,
        'pricing' => 'free',
        'value' => null,
    ];

    checkFails('charge_item_child_prices', [...$base, 'pricing' => 'percent', 'value' => 0]);
    checkFails('charge_item_child_prices', [...$base, 'pricing' => 'percent', 'value' => 101]);
    checkFails('charge_item_child_prices', [...$base, 'pricing' => 'free', 'value' => 1]);
    checkFails('charge_item_child_prices', [...$base, 'pricing' => 'fixed', 'value' => -1]);

    DB::table('charge_item_child_prices')->insert($base);
    checkFails('charge_item_child_prices', $base);
});
