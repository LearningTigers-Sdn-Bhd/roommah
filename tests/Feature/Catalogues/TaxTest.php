<?php

declare(strict_types=1);

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TaxRateType;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Platform\Activity;
use Illuminate\Support\Facades\DB;
use Tests\Support\PropertyTestHelper;

function taxPayload(Tax $tax, array $overrides = []): array
{
    return [
        'name' => $tax->name,
        'code' => $tax->code,
        'rate_type' => $tax->rate_type->value,
        'rate' => $tax->rate,
        'bed_rate' => $tax->bed_rate,
        'is_inclusive' => $tax->is_inclusive,
        'foreign_guests_only' => $tax->foreign_guests_only,
        'collect_at_check_in' => $tax->collect_at_check_in,
        'can_be_waived' => $tax->can_be_waived,
        'registration_number' => $tax->registration_number,
        'enabled' => $tax->enabled,
        ...$overrides,
    ];
}

test('tax routes need settings permission and scope taxes to the property', function () {
    $property = PropertyTestHelper::createProperty();
    $foreign = PropertyTestHelper::createProperty();
    $foreignTax = Tax::factory()->create(['property_id' => $foreign->id]);
    $owner = PropertyTestHelper::addStaff($property);
    $housekeeping = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);

    $this->actingAs($owner)->get(route('catalogues.taxes.index', $property))->assertOk();
    $this->actingAs($housekeeping)->get(route('catalogues.taxes.index', $property))->assertForbidden();

    $this->actingAs($owner)
        ->put(route('catalogues.taxes.update', [$property, $foreignTax]), taxPayload($foreignTax))
        ->assertNotFound();
});

test('a custom tax owns an active posting code', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);

    $this->actingAs($owner)->post(route('catalogues.taxes.store', $property), [
        'name' => 'SST',
        'code' => 'sst',
        'rate_type' => TaxRateType::Percent->value,
        'rate' => '8.00',
        'is_inclusive' => false,
        'foreign_guests_only' => false,
        'collect_at_check_in' => false,
        'can_be_waived' => false,
        'enabled' => true,
    ])->assertRedirect(route('catalogues.taxes.index', $property));

    $tax = $property->taxes()->with('transactionCode')->firstOrFail();

    expect($tax->code)->toBe('SST')
        ->and($tax->transactionCode->code)->toBe('TAX_SST')
        ->and($tax->transactionCode->kind)->toBe(TransactionKind::Tax)
        ->and($tax->transactionCode->is_system)->toBeFalse()
        ->and($tax->transactionCode->active)->toBeTrue()
        ->and($tax->enabled)->toBeTrue()
        ->and(Activity::query()->where('event', 'tax.created')->value('property_id'))->toBe($property->id);
});

test('a custom tax code change moves its posting code, and disabling keeps it active', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $tax = Tax::factory()->create(['property_id' => $property->id, 'name' => 'SST', 'code' => 'SST']);
    $tax->transactionCode->update(['is_system' => false, 'system_key' => null, 'code' => 'TAX_SST']);

    $this->actingAs($owner)->put(
        route('catalogues.taxes.update', [$property, $tax]),
        taxPayload($tax, ['code' => 'GST', 'enabled' => false]),
    )->assertRedirect();

    $tax->refresh();
    expect($tax->transactionCode->refresh()->code)->toBe('TAX_GST')
        ->and($tax->transactionCode->active)->toBeTrue()
        ->and($tax->enabled)->toBeFalse();
});

test('a system tax keeps its posting code', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $tax = Tax::factory()->create(['property_id' => $property->id, 'name' => 'SST', 'code' => 'SST']);
    $postingCode = $tax->transactionCode->code;

    $this->actingAs($owner)->put(
        route('catalogues.taxes.update', [$property, $tax]),
        taxPayload($tax, ['code' => 'SST_CUSTOM']),
    )->assertRedirect();

    expect($tax->refresh()->transactionCode->refresh()->code)->toBe($postingCode)
        ->and($tax->code)->toBe('SST_CUSTOM');
});

test('saving a tax never changes which charges it applies to', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $tax = Tax::factory()->create(['property_id' => $property->id]);
    $source = TransactionCode::factory()->create(['property_id' => $property->id]);
    $tax->applicableTransactionCodes()->attach($source);

    $this->actingAs($owner)->put(
        route('catalogues.taxes.update', [$property, $tax]),
        taxPayload($tax, ['rate' => '9.00']),
    )->assertRedirect();

    expect($tax->applicableTransactionCodes()->pluck('transaction_codes.id')->all())->toBe([$source->id])
        ->and($tax->refresh()->rate)->toBe('9.00');
});

test('an unchanged tax save writes no activity log or code version', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $tax = Tax::factory()->create(['property_id' => $property->id, 'enabled' => true]);

    $this->actingAs($owner)->put(
        route('catalogues.taxes.update', [$property, $tax]),
        taxPayload($tax),
    )->assertRedirect();

    expect($tax->transactionCode->versions()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'tax.updated')->count())->toBe(0);
});

test('tax names, codes and posting codes are unique within the property', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    Tax::factory()->create(['property_id' => $property->id, 'name' => 'SST', 'code' => 'SST']);

    $payload = [
        'name' => 'sst',
        'code' => 'SST',
        'rate_type' => TaxRateType::Percent->value,
        'rate' => '8.00',
        'is_inclusive' => false,
        'foreign_guests_only' => false,
        'collect_at_check_in' => false,
        'can_be_waived' => false,
        'enabled' => true,
    ];

    $this->actingAs($owner)
        ->postJson(route('catalogues.taxes.store', $property), $payload)
        ->assertJsonValidationErrors(['name', 'code']);

    TransactionCode::factory()->create([
        'property_id' => $property->id,
        'code' => 'TAX_GST',
        'name' => 'Reserved posting code',
        'kind' => TransactionKind::Tax,
        'category' => 'tax',
    ]);

    $this->actingAs($owner)
        ->postJson(route('catalogues.taxes.store', $property), [...$payload, 'name' => 'GST', 'code' => 'GST'])
        ->assertJsonValidationErrors('code');
});

test('tax money follows the property currency decimals and percentages use two', function () {
    $property = PropertyTestHelper::createProperty();
    $property->settings()->update(['currency' => 'JPY']);
    $owner = PropertyTestHelper::addStaff($property);

    $payload = [
        'name' => 'Flat fee',
        'code' => 'FLAT_FEE',
        'rate_type' => TaxRateType::Flat->value,
        'rate' => '1000.5',
        'is_inclusive' => false,
        'foreign_guests_only' => false,
        'collect_at_check_in' => false,
        'can_be_waived' => false,
        'enabled' => true,
    ];

    $this->actingAs($owner)
        ->postJson(route('catalogues.taxes.store', $property), $payload)
        ->assertJsonValidationErrors('rate');

    $this->actingAs($owner)
        ->post(route('catalogues.taxes.store', $property), [...$payload, 'rate' => '1000'])
        ->assertRedirect();

    $this->actingAs($owner)
        ->postJson(route('catalogues.taxes.store', $property), [
            ...$payload,
            'name' => 'Percent fee',
            'code' => 'PERCENT_FEE',
            'rate_type' => TaxRateType::Percent->value,
            'rate' => '8.555',
        ])
        ->assertJsonValidationErrors('rate');
});

test('the tax list shows what each tax applies to without an N plus one query', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $room = TransactionCode::factory()->system(SystemTransactionCode::RoomRevenue)->create(['property_id' => $property->id]);

    $count = function () use ($property, $owner): int {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($owner)
            ->get(route('catalogues.taxes.index', $property))
            ->assertOk();

        return count(DB::getQueryLog());
    };

    foreach (range(1, 2) as $index) {
        $tax = Tax::factory()->create(['property_id' => $property->id, 'name' => 'Tax '.$index, 'code' => 'TAX_OPTION_'.$index]);
        $tax->applicableTransactionCodes()->attach($room);
    }

    $count();
    $small = $count();

    foreach (range(3, 20) as $index) {
        $tax = Tax::factory()->create(['property_id' => $property->id, 'name' => 'Tax '.$index, 'code' => 'TAX_OPTION_'.$index]);
        $tax->applicableTransactionCodes()->attach($room);
    }

    $large = $count();

    expect($large)->toBe($small);
});

test('the tax list names room revenue once and a charge item by its name', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $room = TransactionCode::factory()->system(SystemTransactionCode::RoomRevenue)->create(['property_id' => $property->id]);
    $itemTax = Tax::factory()->create(['property_id' => $property->id, 'name' => 'SST', 'code' => 'SST']);
    $itemTax->applicableTransactionCodes()->attach($room);

    $item = ChargeItem::factory()->create(['property_id' => $property->id, 'name' => 'Breakfast']);
    $itemTax->applicableTransactionCodes()->attach($item->transactionCode);

    $this->actingAs($owner)->get(route('catalogues.taxes.index', $property))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('catalogues/taxes')
            ->where('taxes.0.applies_to', ['Room revenue', 'Breakfast']));
});
