<?php

declare(strict_types=1);

use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\PropertyTestHelper;

function taxCheckFails(array $row): void
{
    expect(fn () => DB::transaction(fn () => DB::table('taxes')->insert($row)))
        ->toThrow(QueryException::class);
}

test('tax constraints refuse bad rows', function () {
    $property = PropertyTestHelper::createProperty();
    $base = [
        'property_id' => $property->id,
        'transaction_code_id' => TransactionCode::factory()->create(['property_id' => $property->id])->id,
        'name' => 'SST',
        'code' => 'SST',
        'rate_type' => 'percent',
        'rate' => 8,
        'bed_rate' => null,
        'is_inclusive' => false,
        'foreign_guests_only' => false,
        'collect_at_check_in' => false,
        'can_be_waived' => false,
        'registration_number' => null,
        'enabled' => true,
    ];

    taxCheckFails([...$base, 'name' => ' SST ']);
    taxCheckFails([...$base, 'name' => '']);
    taxCheckFails([...$base, 'code' => 'sst']);
    taxCheckFails([...$base, 'code' => 'SST-1']);
    taxCheckFails([...$base, 'code' => str_repeat('A', 51)]);
    taxCheckFails([...$base, 'rate_type' => 'compound']);
    taxCheckFails([...$base, 'rate' => 0]);
    taxCheckFails([...$base, 'rate' => 101]);
    taxCheckFails([...$base, 'bed_rate' => 10]);
    taxCheckFails([...$base, 'rate_type' => 'flat', 'bed_rate' => -1]);
    taxCheckFails([...$base, 'registration_number' => ' 123 ']);

    DB::table('taxes')->insert($base);
    expect(DB::table('taxes')->where('code', 'SST')->exists())->toBeTrue();
});

test('tax names and codes are unique within a property ignoring case', function () {
    $property = PropertyTestHelper::createProperty();
    Tax::factory()->create(['property_id' => $property->id, 'name' => 'SST', 'code' => 'SST']);

    $base = [
        'property_id' => $property->id,
        'transaction_code_id' => TransactionCode::factory()->create(['property_id' => $property->id])->id,
        'name' => 'SST',
        'code' => 'GST',
        'rate_type' => 'percent',
        'rate' => 8,
        'bed_rate' => null,
        'is_inclusive' => false,
        'foreign_guests_only' => false,
        'collect_at_check_in' => false,
        'can_be_waived' => false,
        'registration_number' => null,
        'enabled' => true,
    ];

    taxCheckFails($base);
    taxCheckFails([...$base, 'name' => 'Other', 'code' => 'SST']);
});

test('a posting code used by a tax cannot be deleted', function () {
    $property = PropertyTestHelper::createProperty();
    $tax = Tax::factory()->create(['property_id' => $property->id]);

    expect(fn () => DB::transaction(fn () => DB::table('transaction_codes')->where('id', $tax->transaction_code_id)->delete()))
        ->toThrow(QueryException::class);
});
