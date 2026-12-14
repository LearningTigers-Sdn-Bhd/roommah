<?php

declare(strict_types=1);

use App\Enums\Catalogues\TransactionCategory;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\Discount;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Catalogues\PropertyBankAccount;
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
    checkFails('transaction_codes', [...$base, 'category' => 'unknown_category']);
    checkFails('transaction_codes', [...$base, 'is_system' => true]);
    checkFails('transaction_codes', [...$base, 'system_key' => 'room_revenue']);
    checkFails('transaction_codes', [...$base, 'code' => str_repeat('A', 21)]);
    checkFails('transaction_codes', [...$base, 'code' => 'TAX_'.str_repeat('A', 50).'X']);
    DB::table('transaction_codes')->insert([...$base, 'code' => 'TAX_'.str_repeat('A', 50)]);
    expect(DB::table('transaction_codes')->where('code', 'like', 'TAX_%')->exists())->toBeTrue();
});

test('every transaction category case is accepted by the database', function () {
    $property = PropertyTestHelper::createProperty();

    foreach (TransactionCategory::cases() as $index => $category) {
        DB::table('transaction_codes')->insert([
            'property_id' => $property->id,
            'system_key' => null,
            'code' => 'CAT_'.$index,
            'name' => 'Category '.$index,
            'kind' => 'charge',
            'category' => $category->value,
            'is_system' => false,
            'active' => true,
        ]);
    }

    expect(DB::table('transaction_codes')->where('property_id', $property->id)->where('code', 'like', 'CAT_%')->count())
        ->toBe(count(TransactionCategory::cases()));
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

test('payment method constraints refuse bad rows', function () {
    $property = PropertyTestHelper::createProperty();
    $item = ChargeItem::factory()->create(['property_id' => $property->id]);
    $base = [
        'property_id' => $property->id,
        'transaction_code_id' => TransactionCode::factory()->create(['property_id' => $property->id])->id,
        'name' => 'Custom card',
        'type' => 'card',
        'surcharge_type' => 'none',
        'surcharge_value' => null,
        'surcharge_charge_item_id' => null,
        'requires_reference' => true,
        'position' => 0,
        'active' => true,
    ];
    checkFails('payment_methods', [...$base, 'name' => ' Card ']);
    checkFails('payment_methods', [...$base, 'name' => '']);
    checkFails('payment_methods', [...$base, 'type' => 'bitcoin']);
    checkFails('payment_methods', [...$base, 'surcharge_value' => 5]);
    checkFails('payment_methods', [
        ...$base,
        'surcharge_type' => 'percent',
        'surcharge_value' => 101,
        'surcharge_charge_item_id' => $item->id,
    ]);
    checkFails('payment_methods', [
        ...$base,
        'surcharge_type' => 'fixed',
        'surcharge_value' => 0,
        'surcharge_charge_item_id' => $item->id,
    ]);
    DB::table('payment_methods')->insert($base);
    checkFails('payment_methods', [
        ...$base,
        'transaction_code_id' => TransactionCode::factory()->create(['property_id' => $property->id])->id,
        'name' => 'CUSTOM CARD',
    ]);
    expect(DB::table('payment_methods')->where('name', 'Custom card')->exists())->toBeTrue();
});

test('discount constraints refuse bad rows', function () {
    $property = PropertyTestHelper::createProperty();
    $codeId = TransactionCode::factory()->create(['property_id' => $property->id])->id;
    $base = [
        'property_id' => $property->id,
        'transaction_code_id' => $codeId,
        'name' => 'Staff rate',
        'type' => 'percent',
        'value' => 10,
        'allow_override' => false,
        'scope' => 'room_only',
        'position' => 0,
        'active' => true,
    ];
    checkFails('discounts', [...$base, 'name' => ' Staff rate ']);
    checkFails('discounts', [...$base, 'type' => 'free']);
    checkFails('discounts', [...$base, 'scope' => 'everything']);
    checkFails('discounts', [...$base, 'value' => 0]);
    checkFails('discounts', [...$base, 'value' => 101]);
    checkFails('discounts', [...$base, 'allow_override' => true]);
    checkFails('discounts', [...$base, 'type' => 'open', 'value' => 5, 'allow_override' => true]);
    checkFails('discounts', [...$base, 'type' => 'fixed', 'value' => 0]);
    DB::table('discounts')->insert($base);
    checkFails('discounts', [
        ...$base,
        'transaction_code_id' => TransactionCode::factory()->create(['property_id' => $property->id])->id,
        'name' => 'STAFF RATE',
    ]);
});

test('bank account constraints refuse bad rows and allow a freed number after soft delete', function () {
    $property = PropertyTestHelper::createProperty();
    $base = [
        'property_id' => $property->id,
        'bank_name' => 'Maybank',
        'account_name' => 'Sand Bay',
        'account_number' => '5123 4567 8901',
        'swift_code' => null,
        'position' => 0,
        'active' => true,
        'deleted_at' => null,
    ];
    checkFails('property_bank_accounts', [...$base, 'bank_name' => ' Maybank ']);
    checkFails('property_bank_accounts', [...$base, 'account_number' => ' 5123 ']);
    checkFails('property_bank_accounts', [...$base, 'swift_code' => 'mbbemykl']);
    checkFails('property_bank_accounts', [...$base, 'swift_code' => 'MBBEMYK']);
    checkFails('property_bank_accounts', [...$base, 'swift_code' => 'MBBEMYKL1234']);
    DB::table('property_bank_accounts')->insert($base);
    checkFails('property_bank_accounts', [
        ...$base,
        'account_number' => '5123-4567-8901',
    ]);

    $existing = PropertyBankAccount::query()->where('property_id', $property->id)->firstOrFail();
    $existing->delete();
    DB::table('property_bank_accounts')->insert($base);

    expect(DB::table('property_bank_accounts')->where('property_id', $property->id)->count())->toBe(2);
});

test('a payment or discount code used by its catalogue row cannot be deleted', function () {
    $property = PropertyTestHelper::createProperty();
    $payment = PaymentMethod::factory()->create(['property_id' => $property->id]);
    $discount = Discount::factory()->create(['property_id' => $property->id]);

    foreach ([$payment->transaction_code_id, $discount->transaction_code_id] as $codeId) {
        expect(fn () => DB::transaction(fn () => DB::table('transaction_codes')->where('id', $codeId)->delete()))
            ->toThrow(QueryException::class);
    }
});
