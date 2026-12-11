<?php

declare(strict_types=1);

use App\Enums\Catalogues\AgeBandPricing;
use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\PolicyRateBasis;
use App\Enums\Catalogues\PolicyScope;
use App\Enums\Catalogues\PolicyTab;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Property\Property;
use App\Services\Catalogues\CancellationSteps;
use Tests\Support\PropertyTestHelper;

function catalogueInputOwner(): array
{
    $property = PropertyTestHelper::createProperty();

    return [$property, PropertyTestHelper::addStaff($property)];
}

function chargeItemPayload(Property $property, array $overrides = []): array
{
    $item = $property->chargeItems()->with('transactionCode')->firstOrFail();

    return [
        'name' => $item->name,
        'code' => $item->transactionCode->code,
        'category' => $item->transactionCode->category->value,
        'description' => null,
        'default_amount' => '20.00',
        'charging_unit' => ChargingUnit::PerGuest->value,
        'allow_override' => true,
        'active' => true,
        ...$overrides,
    ];
}

test('an id that is not a number answers 404', function (string $list, string $id) {
    [$property, $owner] = catalogueInputOwner();

    $this->actingAs($owner)->putJson("/p/{$property->code}/settings/{$list}/{$id}", [])->assertNotFound();
})->with(['taxes', 'charge-items', 'payment-methods', 'discounts', 'bank-accounts'])
    ->with(['abc', '99999999999999999999']);

test('a huge exponent is refused before it is calculated', function () {
    [$property, $owner] = catalogueInputOwner();

    $this->actingAs($owner)->postJson(route('catalogues.room-revenue.policies.preview', [$property, PolicyTab::NoShow]), [
        'charge_mode' => PolicyChargeMode::Percentage->value,
        'percent' => '1e99999999',
        'percent_basis' => PolicyRateBasis::BookedRate->value,
        'applies_to' => PolicyScope::FirstNight->value,
        'own_taxes' => false,
        'text_en' => 'Text.',
        'text_ms' => 'Teks.',
    ])->assertJsonValidationErrors('percent');
});

test('malformed child prices are field errors', function (mixed $childPrices) {
    [$property, $owner] = catalogueInputOwner();
    $item = $property->chargeItems()->firstOrFail();

    $this->actingAs($owner)
        ->putJson(route('catalogues.charge-items.update', [$property, $item]), chargeItemPayload($property, ['child_prices' => $childPrices]))
        ->assertUnprocessable();
})->with([
    'rows that are not lists' => [['abc']],
    'rows without an age group' => [[['pricing' => 'free']]],
    'an age group that is a list' => [[['property_age_group_id' => ['x'], 'pricing' => 'free']]],
    'a value that is a list' => [[['property_age_group_id' => 1, 'pricing' => 'fixed', 'value' => ['x']]]],
]);

test('text sent as a list is a field error', function (string $list, array $payload) {
    [$property, $owner] = catalogueInputOwner();

    $this->actingAs($owner)->postJson("/p/{$property->code}/settings/{$list}", $payload)->assertUnprocessable();
})->with(['taxes', 'charge-items', 'payment-methods', 'discounts', 'bank-accounts'])
    ->with(['list name' => [['name' => ['x'], 'bank_name' => ['x'], 'code' => ['x'], 'rate' => ['x'], 'value' => ['x'], 'rate_type' => 'flat', 'type' => 'fixed']]]);

test('a percentage child price cannot lose its default amount', function () {
    [$property, $owner] = catalogueInputOwner();
    $item = $property->chargeItems()->firstOrFail();

    $this->actingAs($owner)
        ->putJson(route('catalogues.charge-items.update', [$property, $item]), chargeItemPayload($property))
        ->assertRedirect();
    expect($item->childPrices()->where('pricing', AgeBandPricing::Percent)->exists())->toBeTrue();

    $this->actingAs($owner)
        ->putJson(route('catalogues.charge-items.update', [$property, $item]), chargeItemPayload($property, ['default_amount' => null]))
        ->assertUnprocessable();
    expect($item->refresh()->default_amount)->toBe('20.00');
});

test('cancellation steps that were not loaded are an error, not a free cancellation', function () {
    $policy = new RoomRevenuePolicy([
        'code' => SystemTransactionCode::CancellationRevenue,
        'charge_mode' => PolicyChargeMode::FixedAmount,
    ]);

    expect(fn () => (new CancellationSteps)->of($policy))->toThrow(LogicException::class);
});
