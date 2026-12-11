<?php

declare(strict_types=1);

use App\Actions\Catalogues\ReorderChargeItems;
use App\Actions\Property\SaveAgeGroups;
use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Staff\DefaultRoleEnum;
use App\Exceptions\ActionRefused;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\Tax;
use App\Models\Platform\Activity;
use App\Models\Property\PropertyAgeGroup;
use App\Models\User;
use Tests\Support\PropertyTestHelper;

function cataloguePayload(ChargeItem $item, array $overrides = []): array
{
    return [
        'name' => $item->name,
        'code' => $item->transactionCode->code,
        'category' => $item->transactionCode->category->value,
        'description' => null,
        'default_amount' => null,
        'charging_unit' => $item->charging_unit->value,
        'allow_override' => true,
        'auto_add' => false,
        'auto_add_channels' => false,
        'housekeeping_item' => false,
        'active' => $item->active,
        ...$overrides,
    ];
}

test('catalogue routes need settings permission and scope charge items to the property', function () {
    $property = PropertyTestHelper::createProperty();
    $foreign = PropertyTestHelper::createProperty();
    $foreignItem = ChargeItem::factory()->create(['property_id' => $foreign->id]);
    $owner = PropertyTestHelper::addStaff($property);
    $housekeeping = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);

    $this->actingAs($owner)->get(route('catalogues.charge-items.index', $property))->assertOk();
    $this->actingAs($owner)->get(route('catalogues.transaction-codes.index', $property))->assertOk();
    $this->actingAs($housekeeping)->get(route('catalogues.charge-items.index', $property))->assertForbidden();
    $this->actingAs($housekeeping)->get(route('catalogues.transaction-codes.index', $property))->assertForbidden();

    $this->actingAs($owner)
        ->put(route('catalogues.charge-items.update', [$property, $foreignItem]), cataloguePayload($foreignItem))
        ->assertNotFound();
});

test('a charge item starts priced when charging, per item, and in the active list', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);

    $seededCount = $property->chargeItems()->active()->count();

    $this->actingAs($owner)->post(route('catalogues.charge-items.store', $property), [
        'name' => 'Airport transfer',
        'code' => 'airport transfer',
        'category' => TransactionCategory::Fee->value,
    ])->assertRedirect(route('catalogues.charge-items.index', $property));

    $item = $property->chargeItems()->where('name', 'Airport transfer')->with('transactionCode')->firstOrFail();
    expect($item->name)->toBe('Airport transfer')
        ->and($item->transactionCode->code)->toBe('AIRPORT_TRANSFER')
        ->and($item->transactionCode->is_system)->toBeFalse()
        ->and($item->default_amount)->toBeNull()
        ->and($item->allow_override)->toBeTrue()
        ->and($item->auto_add)->toBeFalse()
        ->and($item->auto_add_channels)->toBeFalse()
        ->and($item->active)->toBeTrue()
        ->and($item->position)->toBe($seededCount + 1);

    $this->actingAs($owner)->postJson(route('catalogues.charge-items.store', $property), [
        'name' => 'airport transfer',
        'code' => 'AIRPORT_TRANSFER',
        'category' => TransactionCategory::Fee->value,
    ])->assertJsonValidationErrors(['name', 'code']);
});

test('creating a charge item with category transport works', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);

    $this->actingAs($owner)->post(route('catalogues.charge-items.store', $property), [
        'name' => 'Airport shuttle',
        'code' => 'SHUTTLE',
        'category' => TransactionCategory::Transport->value,
    ])->assertRedirect(route('catalogues.charge-items.index', $property));

    $item = $property->chargeItems()->with('transactionCode')->where('name', 'Airport shuttle')->firstOrFail();
    expect($item->transactionCode->category)->toBe(TransactionCategory::Transport)
        ->and($item->transactionCode->code)->toBe('SHUTTLE');
});

test('money follows the property currency decimals', function () {
    $property = PropertyTestHelper::createProperty();
    $property->settings()->update(['currency' => 'JPY']);
    $owner = PropertyTestHelper::addStaff($property);
    $item = ChargeItem::factory()->create(['property_id' => $property->id]);
    $payload = cataloguePayload($item, ['default_amount' => '1000.5']);

    $this->actingAs($owner)
        ->putJson(route('catalogues.charge-items.update', [$property, $item]), $payload)
        ->assertJsonValidationErrors('default_amount');

    $this->actingAs($owner)
        ->put(route('catalogues.charge-items.update', [$property, $item]), cataloguePayload($item, ['default_amount' => '1000']))
        ->assertRedirect();
});

test('a system charge item may change its code but never its category', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $item = $property->chargeItems()
        ->whereHas('transactionCode', fn ($query) => $query->where('system_key', SystemTransactionCode::FoodAndBeverageRevenue->value))
        ->with('transactionCode')
        ->firstOrFail();

    $this->actingAs($owner)->put(route('catalogues.charge-items.update', [$property, $item]), cataloguePayload($item, [
        'name' => 'Food and drink',
        'code' => 'FNB_NEW',
        'category' => TransactionCategory::Other->value,
    ]))->assertRedirect();

    $item->refresh()->load('transactionCode');
    expect($item->transactionCode->code)->toBe('FNB_NEW')
        ->and($item->transactionCode->category)->toBe(TransactionCategory::FoodAndBeverage)
        ->and($item->name)->toBe('Food and drink');
});

test('archive mirrors the code, and reactivation returns at the end of the list', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $first = ChargeItem::factory()->create(['property_id' => $property->id, 'position' => 1]);
    $second = ChargeItem::factory()->create(['property_id' => $property->id, 'position' => 2]);

    $this->actingAs($owner)->put(
        route('catalogues.charge-items.update', [$property, $first]),
        cataloguePayload($first, ['active' => false]),
    )->assertRedirect();

    expect($first->refresh()->active)->toBeFalse()
        ->and($first->transactionCode->refresh()->active)->toBeFalse();

    $this->actingAs($owner)->put(
        route('catalogues.charge-items.update', [$property, $first]),
        cataloguePayload($first, ['active' => true]),
    )->assertRedirect();

    expect($first->refresh()->active)->toBeTrue()
        ->and($first->position)->toBeGreaterThan($second->position);
});

test('an unchanged save writes no activity log or code version', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $item = ChargeItem::factory()->create(['property_id' => $property->id]);

    $this->actingAs($owner)->put(
        route('catalogues.charge-items.update', [$property, $item]),
        cataloguePayload($item),
    )->assertRedirect();

    expect($item->transactionCode->versions()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'charge_item.updated')->count())->toBe(0);
});

test('reorder accepts exactly the active charge items', function () {
    $property = PropertyTestHelper::createProperty();
    $actor = User::factory()->create();
    $seededIds = $property->chargeItems()->active()->ordered()->pluck('id')->all();
    $first = ChargeItem::factory()->create(['property_id' => $property->id, 'position' => 10]);
    $second = ChargeItem::factory()->create(['property_id' => $property->id, 'position' => 11]);
    $archived = ChargeItem::factory()->create(['property_id' => $property->id, 'position' => 12, 'active' => false]);
    $foreign = ChargeItem::factory()->create();

    $reordered = [$second->id, $first->id, ...$seededIds];
    app(ReorderChargeItems::class)($property, $actor, $reordered);
    expect($second->refresh()->position)->toBe(1)
        ->and($first->refresh()->position)->toBe(2);

    foreach ([[$second->id], [...$reordered, $archived->id], [...$reordered, $foreign->id]] as $ids) {
        expect(fn () => app(ReorderChargeItems::class)($property, $actor, $ids))
            ->toThrow(ActionRefused::class);
    }
});

test('child prices exist only for units that price children and follow the property age groups', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $item = ChargeItem::factory()->create(['property_id' => $property->id]);
    $groups = $property->ageGroups()->get();

    $prices = $groups->map(fn ($group): array => [
        'property_age_group_id' => $group->id,
        'pricing' => 'percent',
        'value' => '50',
    ])->all();

    $this->actingAs($owner)->put(route('catalogues.charge-items.update', [$property, $item]), cataloguePayload($item, [
        'default_amount' => '10.00',
        'charging_unit' => 'per_guest_night',
        'child_prices' => $prices,
    ]))->assertRedirect();

    $saved = $item->childPrices()->orderBy('property_age_group_id')->get();
    expect($saved)->toHaveCount(2)
        ->and($saved->pluck('value')->all())->toBe(['50.00', '50.00']);

    $foreignGroup = PropertyAgeGroup::factory()->create();
    $this->actingAs($owner)->putJson(route('catalogues.charge-items.update', [$property, $item]), cataloguePayload($item, [
        'default_amount' => '10.00',
        'charging_unit' => 'per_guest_night',
        'child_prices' => [['property_age_group_id' => $foreignGroup->id, 'pricing' => 'free', 'value' => null]],
    ]))->assertJsonValidationErrors('child_prices.0.property_age_group_id');

    $this->actingAs($owner)->putJson(route('catalogues.charge-items.update', [$property, $item]), cataloguePayload($item, [
        'default_amount' => null,
        'charging_unit' => 'per_guest',
        'child_prices' => $groups->map(fn ($group): array => [
            'property_age_group_id' => $group->id,
            'pricing' => 'percent',
            'value' => '50',
        ])->all(),
    ]))->assertJsonValidationErrors('child_prices.0.pricing');
});

test('a new age group adds a child price and marks the item for review', function () {
    $property = PropertyTestHelper::createProperty();
    $actor = User::factory()->create();
    $item = ChargeItem::factory()->create([
        'property_id' => $property->id,
        'charging_unit' => ChargingUnit::PerGuestNight,
        'default_amount' => '10.00',
    ]);
    $groups = $property->ageGroups()->get();

    app(SaveAgeGroups::class)($property, $actor, [
        ['id' => $groups[0]->id, 'label' => $groups[0]->label, 'max_age' => $groups[0]->max_age],
        ['id' => $groups[1]->id, 'label' => $groups[1]->label, 'max_age' => $groups[1]->max_age],
        ['label' => 'Teen', 'max_age' => 17],
    ]);

    $item->refresh();
    expect($item->childPrices()->count())->toBe(3)
        ->and($item->needs_child_price_review)->toBeTrue();
});

test('a charge item applies taxes from the same property only', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $item = ChargeItem::factory()->create(['property_id' => $property->id]);
    $first = Tax::factory()->create(['property_id' => $property->id]);
    $second = Tax::factory()->create(['property_id' => $property->id]);

    $payload = cataloguePayload($item, ['tax_ids' => [$first->id, $second->id]]);
    $this->actingAs($owner)->put(route('catalogues.charge-items.update', [$property, $item]), $payload)->assertRedirect();

    expect($item->taxes()->orderBy('taxes.id')->pluck('taxes.id')->all())->toBe([$first->id, $second->id]);

    $logCount = Activity::query()->where('event', 'charge_item.updated')->count();
    $this->actingAs($owner)->put(route('catalogues.charge-items.update', [$property, $item]), $payload)->assertRedirect();
    expect(Activity::query()->where('event', 'charge_item.updated')->count())->toBe($logCount);

    $this->actingAs($owner)->put(route('catalogues.charge-items.update', [$property, $item]), cataloguePayload($item, ['tax_ids' => [$first->id]]))
        ->assertRedirect();
    expect($item->taxes()->pluck('taxes.id')->all())->toBe([$first->id]);

    $foreignTax = Tax::factory()->create();
    $this->actingAs($owner)->putJson(route('catalogues.charge-items.update', [$property, $item]), cataloguePayload($item, ['tax_ids' => [$foreignTax->id]]))
        ->assertJsonValidationErrors('tax_ids.0');
});
