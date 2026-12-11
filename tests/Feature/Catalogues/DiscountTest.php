<?php

declare(strict_types=1);

use App\Actions\Catalogues\ReorderDiscounts;
use App\Enums\Catalogues\DiscountScope;
use App\Enums\Catalogues\DiscountType;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Staff\DefaultRoleEnum;
use App\Exceptions\ActionRefused;
use App\Models\Catalogues\Discount;
use App\Models\Catalogues\TransactionCode;
use App\Models\Platform\Activity;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

function discountPayload(Discount $discount, array $overrides = []): array
{
    return [
        'name' => $discount->name,
        'code' => $discount->transactionCode->code,
        'type' => $discount->type->value,
        'value' => $discount->value,
        'allow_override' => $discount->allow_override,
        'scope' => $discount->scope->value,
        'transaction_code_ids' => $discount->selectedTransactionCodes()->pluck('transaction_codes.id')->all(),
        'active' => $discount->active,
        ...$overrides,
    ];
}

test('discount routes need settings permission and scope discounts to the property', function () {
    $property = PropertyTestHelper::createProperty();
    $foreign = PropertyTestHelper::createProperty();
    $foreignDiscount = Discount::factory()->create(['property_id' => $foreign->id]);
    $owner = PropertyTestHelper::addStaff($property);
    $housekeeping = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);

    $this->actingAs($owner)
        ->get(route('catalogues.discounts.index', $property))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('catalogues/discounts')
            ->has('discounts', 1)
            ->has('charges', 11));

    $this->actingAs($housekeeping)
        ->get(route('catalogues.discounts.index', $property))
        ->assertForbidden();

    $this->actingAs($owner)
        ->put(route('catalogues.discounts.update', [$property, $foreignDiscount]), discountPayload($foreignDiscount))
        ->assertNotFound();
});

test('a discount owns an adjustment code and honours its pricing type', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);

    $this->actingAs($owner)->post(route('catalogues.discounts.store', $property), [
        'name' => 'Staff rate',
        'code' => 'staff rate',
        'type' => DiscountType::Percent->value,
        'value' => '10.00',
        'allow_override' => true,
        'scope' => DiscountScope::RoomOnly->value,
        'transaction_code_ids' => [],
        'active' => true,
    ])->assertRedirect(route('catalogues.discounts.index', $property));

    $discount = $property->discounts()->where('name', 'Staff rate')->with('transactionCode')->firstOrFail();
    expect($discount->transactionCode->code)->toBe('STAFF_RATE')
        ->and($discount->transactionCode->kind)->toBe(TransactionKind::Adjustment)
        ->and($discount->transactionCode->category)->toBe(TransactionCategory::Discount)
        ->and($discount->transactionCode->is_system)->toBeFalse()
        ->and($discount->allow_override)->toBeFalse()
        ->and($discount->selectedTransactionCodes()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'discount.created')->value('property_id'))->toBe($property->id);

    $this->actingAs($owner)->post(route('catalogues.discounts.store', $property), [
        'name' => 'Flexible',
        'code' => 'FLEXIBLE',
        'type' => DiscountType::Open->value,
        'value' => '50',
        'allow_override' => false,
        'scope' => DiscountScope::AllCharges->value,
        'transaction_code_ids' => [],
        'active' => true,
    ])->assertRedirect();

    $open = $property->discounts()->where('name', 'Flexible')->firstOrFail();
    expect($open->value)->toBeNull()
        ->and($open->allow_override)->toBeTrue();
});

test('discount values follow their type, currency decimals and the two-decimal percent limit', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $base = [
        'name' => 'Test discount',
        'code' => 'TEST_DISCOUNT',
        'type' => DiscountType::Percent->value,
        'value' => '10.00',
        'allow_override' => false,
        'scope' => DiscountScope::RoomOnly->value,
        'transaction_code_ids' => [],
        'active' => true,
    ];

    foreach (['0', '101', '10.555'] as $value) {
        $this->actingAs($owner)->postJson(route('catalogues.discounts.store', $property), [...$base, 'value' => $value])
            ->assertJsonValidationErrors('value');
    }

    $this->actingAs($owner)->post(route('catalogues.discounts.store', $property), $base)->assertRedirect();
    $property->settings()->update(['currency' => 'JPY']);
    $this->actingAs($owner)->postJson(route('catalogues.discounts.store', $property), [
        ...$base,
        'name' => 'Fixed discount',
        'code' => 'FIXED_DISCOUNT',
        'type' => DiscountType::Fixed->value,
        'value' => '50.5',
    ])->assertJsonValidationErrors('value');
    $this->actingAs($owner)->post(route('catalogues.discounts.store', $property), [
        ...$base,
        'name' => 'Fixed discount',
        'code' => 'FIXED_DISCOUNT',
        'type' => DiscountType::Fixed->value,
        'value' => '50',
    ])->assertRedirect();
});

test('a selected discount needs at least one non-tax charge code from the property', function () {
    $property = PropertyTestHelper::createProperty();
    $foreign = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $charge = TransactionCode::factory()->create(['property_id' => $property->id, 'kind' => TransactionKind::Charge]);
    $tax = TransactionCode::factory()->create(['property_id' => $property->id, 'kind' => TransactionKind::Tax, 'category' => TransactionCategory::Tax]);
    $payment = TransactionCode::factory()->create(['property_id' => $property->id, 'kind' => TransactionKind::Payment]);
    $foreignCode = TransactionCode::factory()->create(['property_id' => $foreign->id, 'kind' => TransactionKind::Charge]);
    $base = [
        'name' => 'Selected discount',
        'code' => 'SELECTED_DISCOUNT',
        'type' => DiscountType::Percent->value,
        'value' => '10.00',
        'allow_override' => false,
        'scope' => DiscountScope::Selected->value,
        'transaction_code_ids' => [],
        'active' => true,
    ];

    $this->actingAs($owner)->postJson(route('catalogues.discounts.store', $property), $base)
        ->assertJsonValidationErrors('transaction_code_ids');
    foreach ([$tax, $payment, $foreignCode] as $code) {
        $this->actingAs($owner)->postJson(route('catalogues.discounts.store', $property), [
            ...$base,
            'transaction_code_ids' => [$code->id],
        ])->assertJsonValidationErrors('transaction_code_ids');
    }

    $this->actingAs($owner)->post(route('catalogues.discounts.store', $property), [
        ...$base,
        'transaction_code_ids' => [$charge->id],
    ])->assertRedirect();
    expect($property->discounts()->where('name', 'Selected discount')->firstOrFail()->selectedTransactionCodes()->pluck('transaction_codes.id')->all())->toBe([$charge->id]);
});

test('renaming a discount renames its code, and archive mirrors it', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $first = Discount::factory()->create(['property_id' => $property->id, 'position' => 1]);
    $second = Discount::factory()->create(['property_id' => $property->id, 'position' => 2]);

    $this->actingAs($owner)->put(route('catalogues.discounts.update', [$property, $first]), discountPayload($first, [
        'name' => 'Long stay',
        'code' => 'LONG_STAY',
    ]))->assertRedirect();

    $first->refresh()->load('transactionCode');
    expect($first->transactionCode->code)->toBe('LONG_STAY')
        ->and($first->transactionCode->name)->toBe('Long stay')
        ->and($first->transactionCode->versions()->count())->toBe(1);

    $this->actingAs($owner)->put(route('catalogues.discounts.update', [$property, $first]), discountPayload($first, [
        'active' => false,
    ]))->assertRedirect();
    expect($first->refresh()->active)->toBeFalse()
        ->and($first->transactionCode->refresh()->active)->toBeFalse();

    $this->actingAs($owner)->put(route('catalogues.discounts.update', [$property, $first]), discountPayload($first, [
        'active' => true,
    ]))->assertRedirect();
    expect($first->refresh()->active)->toBeTrue()
        ->and($first->position)->toBeGreaterThan($second->position);
});

test('an unchanged discount save writes no activity log or code version', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $discount = Discount::factory()->create(['property_id' => $property->id]);

    $this->actingAs($owner)->put(
        route('catalogues.discounts.update', [$property, $discount]),
        discountPayload($discount),
    )->assertRedirect();

    expect($discount->transactionCode->versions()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'discount.updated')->count())->toBe(0);
});

test('reorder accepts exactly the active discounts', function () {
    $property = PropertyTestHelper::createProperty();
    $actor = User::factory()->create();
    $seededIds = $property->discounts()->active()->ordered()->pluck('id')->all();
    $first = Discount::factory()->create(['property_id' => $property->id, 'position' => 10]);
    $second = Discount::factory()->create(['property_id' => $property->id, 'position' => 11]);
    $archived = Discount::factory()->create(['property_id' => $property->id, 'position' => 12, 'active' => false]);
    $foreign = Discount::factory()->create();

    $reordered = [$second->id, $first->id, ...$seededIds];
    app(ReorderDiscounts::class)($property, $actor, $reordered);
    expect($second->refresh()->position)->toBe(1)
        ->and($first->refresh()->position)->toBe(2);

    foreach ([[$second->id], [...$reordered, $archived->id], [...$reordered, $foreign->id]] as $ids) {
        expect(fn () => app(ReorderDiscounts::class)($property, $actor, $ids))
            ->toThrow(ActionRefused::class);
    }
});
