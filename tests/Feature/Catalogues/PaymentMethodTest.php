<?php

declare(strict_types=1);

use App\Actions\Catalogues\ReorderPaymentMethods;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Catalogues\SurchargeType;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Staff\DefaultRoleEnum;
use App\Exceptions\ActionRefused;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Platform\Activity;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

function paymentPayload(PaymentMethod $method, array $overrides = []): array
{
    return [
        'name' => $method->name,
        'code' => $method->transactionCode->code,
        'surcharge_type' => $method->surcharge_type->value,
        'surcharge_value' => $method->surcharge_value,
        'surcharge_charge_item_id' => $method->surcharge_charge_item_id,
        'requires_reference' => $method->requires_reference,
        'active' => $method->active,
        ...$overrides,
    ];
}

test('payment method routes need settings permission and scope methods to the property', function () {
    $property = PropertyTestHelper::createProperty();
    $foreign = PropertyTestHelper::createProperty();
    $foreignMethod = PaymentMethod::factory()->create(['property_id' => $foreign->id]);
    $online = PaymentMethod::factory()->create([
        'property_id' => $property->id,
        'type' => PaymentMethodType::Online,
        'name' => 'Online',
    ]);
    $owner = PropertyTestHelper::addStaff($property);
    $housekeeping = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);

    $this->actingAs($owner)
        ->get(route('catalogues.payment-methods.index', $property))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('catalogues/payment-methods')
            ->has('methods', 0));

    $this->actingAs($housekeeping)
        ->get(route('catalogues.payment-methods.index', $property))
        ->assertForbidden();

    $this->actingAs($owner)
        ->put(route('catalogues.payment-methods.update', [$property, $foreignMethod]), paymentPayload($foreignMethod))
        ->assertNotFound();

    $this->actingAs($owner)
        ->put(route('catalogues.payment-methods.update', [$property, $online]), paymentPayload($online))
        ->assertNotFound();
});

test('a payment method starts with its own payment code at the end of the list', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $existing = PaymentMethod::factory()->create(['property_id' => $property->id, 'position' => 1]);

    $this->actingAs($owner)->post(route('catalogues.payment-methods.store', $property), [
        'name' => 'DuitNow QR',
        'code' => 'duitnow qr',
        'type' => PaymentMethodType::EWallet->value,
        'surcharge_type' => SurchargeType::None->value,
        'requires_reference' => true,
        'active' => true,
    ])->assertRedirect(route('catalogues.payment-methods.index', $property));

    $method = $property->paymentMethods()->where('name', 'DuitNow QR')->with('transactionCode')->firstOrFail();
    expect($method->transactionCode->code)->toBe('DUITNOW_QR')
        ->and($method->transactionCode->kind)->toBe(TransactionKind::Payment)
        ->and($method->transactionCode->category)->toBe(TransactionCategory::EWallet)
        ->and($method->transactionCode->is_system)->toBeFalse()
        ->and($method->position)->toBeGreaterThan($existing->position)
        ->and(Activity::query()->where('event', 'payment_method.created')->value('property_id'))->toBe($property->id);

    $this->actingAs($owner)->postJson(route('catalogues.payment-methods.store', $property), [
        'name' => 'Online',
        'code' => 'ONLINE_NEW',
        'type' => PaymentMethodType::Online->value,
        'surcharge_type' => SurchargeType::None->value,
        'requires_reference' => false,
        'active' => true,
    ])->assertJsonValidationErrors('type');
});

test('payment method names and codes are unique within a property', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $existing = PaymentMethod::factory()->create(['property_id' => $property->id, 'name' => 'Cash']);
    $existing->transactionCode()->update(['code' => 'CASH_DESK']);
    $payload = [
        'name' => 'Counter cash',
        'code' => 'COUNTER',
        'type' => PaymentMethodType::Cash->value,
        'surcharge_type' => SurchargeType::None->value,
        'requires_reference' => false,
        'active' => true,
    ];

    $this->actingAs($owner)->post(route('catalogues.payment-methods.store', $property), $payload)
        ->assertRedirect();
    $this->actingAs($owner)->postJson(route('catalogues.payment-methods.store', $property), $payload)
        ->assertJsonValidationErrors(['name', 'code']);
});

test('a payment method type never changes', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $method = PaymentMethod::factory()->create(['property_id' => $property->id, 'type' => PaymentMethodType::Cash]);

    $this->actingAs($owner)->put(
        route('catalogues.payment-methods.update', [$property, $method]),
        paymentPayload($method, ['type' => PaymentMethodType::Card->value]),
    )->assertRedirect();

    expect($method->refresh()->type)->toBe(PaymentMethodType::Cash);
});

test('surcharge values and charge items are checked', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $item = ChargeItem::factory()->create(['property_id' => $property->id]);
    $archived = ChargeItem::factory()->create(['property_id' => $property->id, 'active' => false]);
    $foreign = ChargeItem::factory()->create();
    $method = PaymentMethod::factory()->create(['property_id' => $property->id]);

    $payload = paymentPayload($method, [
        'surcharge_type' => SurchargeType::Percent->value,
        'surcharge_value' => '2.00',
        'surcharge_charge_item_id' => $item->id,
    ]);
    $this->actingAs($owner)->put(route('catalogues.payment-methods.update', [$property, $method]), $payload)
        ->assertRedirect();

    $this->actingAs($owner)->putJson(route('catalogues.payment-methods.update', [$property, $method]), [
        ...$payload,
        'surcharge_value' => '100.01',
    ])->assertJsonValidationErrors('surcharge_value');
    $this->actingAs($owner)->putJson(route('catalogues.payment-methods.update', [$property, $method]), [
        ...$payload,
        'surcharge_type' => SurchargeType::Fixed->value,
        'surcharge_value' => '0',
    ])->assertJsonValidationErrors('surcharge_value');
    $this->actingAs($owner)->putJson(route('catalogues.payment-methods.update', [$property, $method]), [
        ...$payload,
        'surcharge_charge_item_id' => $foreign->id,
    ])->assertJsonValidationErrors('surcharge_charge_item_id');
    $this->actingAs($owner)->putJson(route('catalogues.payment-methods.update', [$property, $method]), [
        ...$payload,
        'surcharge_charge_item_id' => $archived->id,
    ])->assertJsonValidationErrors('surcharge_charge_item_id');
});

test('fixed surcharge follows the property currency decimals', function () {
    $property = PropertyTestHelper::createProperty();
    $property->settings()->update(['currency' => 'JPY']);
    $owner = PropertyTestHelper::addStaff($property);
    $item = ChargeItem::factory()->create(['property_id' => $property->id]);
    $method = PaymentMethod::factory()->create(['property_id' => $property->id]);
    $payload = paymentPayload($method, [
        'surcharge_type' => SurchargeType::Fixed->value,
        'surcharge_value' => '100.5',
        'surcharge_charge_item_id' => $item->id,
    ]);

    $this->actingAs($owner)->putJson(route('catalogues.payment-methods.update', [$property, $method]), $payload)
        ->assertJsonValidationErrors('surcharge_value');
    $this->actingAs($owner)->put(route('catalogues.payment-methods.update', [$property, $method]), [
        ...$payload,
        'surcharge_value' => '100',
    ])->assertRedirect();
});

test('renaming a payment method renames its code, and archive mirrors it', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $first = PaymentMethod::factory()->create(['property_id' => $property->id, 'position' => 1]);
    $second = PaymentMethod::factory()->create(['property_id' => $property->id, 'position' => 2]);

    $this->actingAs($owner)->put(route('catalogues.payment-methods.update', [$property, $first]), paymentPayload($first, [
        'name' => 'Front desk card',
        'code' => 'FRONT_CARD',
    ]))->assertRedirect();

    $first->refresh()->load('transactionCode');
    expect($first->transactionCode->code)->toBe('FRONT_CARD')
        ->and($first->transactionCode->name)->toBe('Front desk card')
        ->and($first->transactionCode->versions()->count())->toBe(1);

    $this->actingAs($owner)->put(route('catalogues.payment-methods.update', [$property, $first]), paymentPayload($first, [
        'active' => false,
    ]))->assertRedirect();
    expect($first->refresh()->active)->toBeFalse()
        ->and($first->transactionCode->refresh()->active)->toBeFalse();

    $this->actingAs($owner)->put(route('catalogues.payment-methods.update', [$property, $first]), paymentPayload($first, [
        'active' => true,
    ]))->assertRedirect();
    expect($first->refresh()->active)->toBeTrue()
        ->and($first->position)->toBeGreaterThan($second->position);
});

test('an unchanged payment method save writes no activity log or code version', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $method = PaymentMethod::factory()->create(['property_id' => $property->id]);

    $this->actingAs($owner)->put(
        route('catalogues.payment-methods.update', [$property, $method]),
        paymentPayload($method),
    )->assertRedirect();

    expect($method->transactionCode->versions()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'payment_method.updated')->count())->toBe(0);
});

test('reorder accepts exactly the visible active payment methods', function () {
    $property = PropertyTestHelper::createProperty();
    $actor = User::factory()->create();
    $first = PaymentMethod::factory()->create(['property_id' => $property->id, 'position' => 1]);
    $second = PaymentMethod::factory()->create(['property_id' => $property->id, 'position' => 2]);
    $archived = PaymentMethod::factory()->create(['property_id' => $property->id, 'position' => 3, 'active' => false]);
    $online = PaymentMethod::factory()->create([
        'property_id' => $property->id,
        'position' => 4,
        'type' => PaymentMethodType::Online,
    ]);
    $foreign = PaymentMethod::factory()->create();

    app(ReorderPaymentMethods::class)($property, $actor, [$second->id, $first->id]);
    expect($second->refresh()->position)->toBe(1)
        ->and($first->refresh()->position)->toBe(2);

    foreach ([[$second->id], [$second->id, $first->id, $archived->id], [$second->id, $first->id, $online->id], [$second->id, $first->id, $foreign->id]] as $ids) {
        expect(fn () => app(ReorderPaymentMethods::class)($property, $actor, $ids))
            ->toThrow(ActionRefused::class);
    }
});
