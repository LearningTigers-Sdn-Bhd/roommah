<?php

declare(strict_types=1);

use App\Actions\Catalogues\SeedCatalogueDefaults;
use App\Actions\Property\CreateProperty;
use App\Enums\Catalogues\DiscountScope;
use App\Enums\Catalogues\DiscountType;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TaxRateType;
use App\Enums\Property\PropertyType;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use App\Models\User;

test('creating a Malaysian property through CreateProperty seeds full working catalogues', function () {
    $admin = User::factory()->create();
    $property = app(CreateProperty::class)($admin, 'Sand Bay Resort', PropertyType::Resort, 'MY');

    expect($property->transactionCodes()->count())->toBe(count(SystemTransactionCode::cases()))
        ->and($property->chargeItems()->ordered()->pluck('name')->all())->toBe([
            'Food and beverage',
            'Laundry',
            'Minibar',
            'General fee',
            'Damage',
        ])
        ->and($property->paymentMethods()->count())->toBe(8)
        ->and($property->taxes()->count())->toBe(2)
        ->and($property->discounts()->count())->toBe(1)
        ->and($property->roomRevenuePolicies()->count())->toBe(4);

    $methods = $property->paymentMethods()->get()->keyBy(fn ($method) => $method->type->value);
    expect($methods[PaymentMethodType::Cash->value]->active)->toBeTrue()
        ->and($methods[PaymentMethodType::Cash->value]->requires_reference)->toBeFalse()
        ->and($methods[PaymentMethodType::Card->value]->active)->toBeTrue()
        ->and($methods[PaymentMethodType::Card->value]->requires_reference)->toBeTrue()
        ->and($methods[PaymentMethodType::BankTransfer->value]->active)->toBeTrue()
        ->and($methods[PaymentMethodType::BankTransfer->value]->requires_reference)->toBeTrue()
        ->and($methods[PaymentMethodType::EWallet->value]->active)->toBeTrue()
        ->and($methods[PaymentMethodType::EWallet->value]->requires_reference)->toBeTrue()
        ->and($methods[PaymentMethodType::OtaCollected->value]->active)->toBeTrue()
        ->and($methods[PaymentMethodType::OtaCollected->value]->requires_reference)->toBeFalse()
        ->and($methods[PaymentMethodType::Online->value]->active)->toBeTrue()
        ->and($methods[PaymentMethodType::Online->value]->requires_reference)->toBeFalse()
        ->and($methods[PaymentMethodType::DirectBill->value]->active)->toBeFalse()
        ->and($methods[PaymentMethodType::DirectBill->value]->requires_reference)->toBeFalse()
        ->and($methods[PaymentMethodType::OldSystem->value]->active)->toBeFalse()
        ->and($methods[PaymentMethodType::OldSystem->value]->requires_reference)->toBeTrue();

    $sst = $property->taxes()->where('code', 'SST')->with('applicableTransactionCodes')->firstOrFail();
    expect($sst->name)->toBe('Service Tax (SST)')
        ->and($sst->rate_type)->toBe(TaxRateType::Percent)
        ->and($sst->rate)->toBe('8.00')
        ->and($sst->is_inclusive)->toBeFalse()
        ->and($sst->foreign_guests_only)->toBeFalse()
        ->and($sst->enabled)->toBeFalse()
        ->and($sst->applicableTransactionCodes->pluck('system_key')->sort()->values()->all())
        ->toBe(collect(SystemTransactionCode::roomRevenueKeys())->sort()->values()->all());

    $ttx = $property->taxes()->where('code', 'TTX')->with('applicableTransactionCodes')->firstOrFail();
    expect($ttx->name)->toBe('Tourism tax')
        ->and($ttx->rate_type)->toBe(TaxRateType::Flat)
        ->and($ttx->rate)->toBe('10.00')
        ->and($ttx->is_inclusive)->toBeFalse()
        ->and($ttx->foreign_guests_only)->toBeTrue()
        ->and($ttx->collect_at_check_in)->toBeTrue()
        ->and($ttx->can_be_waived)->toBeTrue()
        ->and($ttx->enabled)->toBeFalse()
        ->and($ttx->applicableTransactionCodes)->toHaveCount(5);

    $discount = $property->discounts()->firstOrFail();
    expect($discount->name)->toBe('Discount')
        ->and($discount->type)->toBe(DiscountType::Open)
        ->and($discount->scope)->toBe(DiscountScope::AllCharges)
        ->and($discount->active)->toBeTrue();

    foreach ($property->roomRevenuePolicies as $policy) {
        expect($policy->charge_mode)->toBe(PolicyChargeMode::Free)
            ->and($policy->text_en)->not->toBeEmpty()
            ->and($policy->text_ms)->not->toBeEmpty();
    }
});

test('a non-Malaysian property gets no Malaysian tax codes, tax presets or local payment methods', function () {
    $admin = User::factory()->create();
    $property = app(CreateProperty::class)($admin, 'Marina Hotel', PropertyType::Hotel, 'SG');

    expect($property->taxes()->count())->toBe(0)
        ->and($property->transactionCodes()->whereIn('system_key', [
            SystemTransactionCode::SstTax->value,
            SystemTransactionCode::TourismTax->value,
        ])->exists())->toBeFalse()
        ->and($property->paymentMethods()->whereIn('type', [
            PaymentMethodType::EWallet->value,
            PaymentMethodType::OtaCollected->value,
        ])->exists())->toBeFalse()
        ->and($property->paymentMethods()->count())->toBe(6)
        ->and($property->roomRevenuePolicies()->count())->toBe(4);
});

test('seeding twice is idempotent, preserves staff edits, restores missing rows and handles code or name collisions', function () {
    $previousLocale = app()->getLocale();
    app()->setLocale('ms');

    try {
        $property = Property::factory()->create(['country_code' => 'MY']);

        // Pre-occupy ROOM code and Laundry charge item name before seeding.
        TransactionCode::factory()->create([
            'property_id' => $property->id,
            'code' => 'ROOM',
            'name' => 'Custom room code',
        ]);
        ChargeItem::factory()->create([
            'property_id' => $property->id,
            'name' => 'Laundry',
        ]);

        app(SeedCatalogueDefaults::class)($property);

        $roomSystemCode = $property->transactionCodes()
            ->where('system_key', SystemTransactionCode::RoomRevenue->value)
            ->firstOrFail();
        expect($roomSystemCode->code)->toBe('ROOM_2')
            ->and($roomSystemCode->name)->toBe('Room revenue')
            ->and($property->chargeItems()->where('name', 'Laundry')->count())->toBe(1);

        // Staff edit existing rows and delete one policy row.
        $sst = $property->taxes()->where('code', 'SST')->firstOrFail();
        $sst->update(['name' => 'Custom SST', 'rate' => '6.00', 'enabled' => true]);
        $property->roomRevenuePolicies()->where('code', SystemTransactionCode::NoShowRevenue->value)->delete();

        $codeCount = $property->transactionCodes()->count();
        $itemCount = $property->chargeItems()->count();
        $methodCount = $property->paymentMethods()->count();
        $taxCount = $property->taxes()->count();
        $discountCount = $property->discounts()->count();

        app(SeedCatalogueDefaults::class)($property);

        expect($property->transactionCodes()->count())->toBe($codeCount)
            ->and($property->chargeItems()->count())->toBe($itemCount)
            ->and($property->paymentMethods()->count())->toBe($methodCount)
            ->and($property->taxes()->count())->toBe($taxCount)
            ->and($property->discounts()->count())->toBe($discountCount)
            ->and($property->roomRevenuePolicies()->count())->toBe(4)
            ->and($sst->refresh()->name)->toBe('Custom SST')
            ->and($sst->rate)->toBe('6.00')
            ->and($sst->enabled)->toBeTrue();
    } finally {
        app()->setLocale($previousLocale);
    }
});

test('the catalogues:seed command seeds one property or all properties idempotently', function () {
    $first = Property::factory()->create(['country_code' => 'MY']);
    $second = Property::factory()->create(['country_code' => 'TH']);

    $this->artisan('catalogues:seed', ['property' => $first->code])->assertSuccessful();
    expect($first->roomRevenuePolicies()->count())->toBe(4)
        ->and($second->roomRevenuePolicies()->count())->toBe(0);

    $this->artisan('catalogues:seed')->assertSuccessful();
    expect($second->roomRevenuePolicies()->count())->toBe(4)
        ->and($second->taxes()->count())->toBe(0);

    $firstCounts = [
        $first->transactionCodes()->count(),
        $first->chargeItems()->count(),
        $first->paymentMethods()->count(),
        $first->taxes()->count(),
        $first->discounts()->count(),
        $first->roomRevenuePolicies()->count(),
    ];

    $this->artisan('catalogues:seed')->assertSuccessful();

    expect([
        $first->transactionCodes()->count(),
        $first->chargeItems()->count(),
        $first->paymentMethods()->count(),
        $first->taxes()->count(),
        $first->discounts()->count(),
        $first->roomRevenuePolicies()->count(),
    ])->toBe($firstCounts);

    $this->artisan('catalogues:seed', ['property' => 'RH999999'])->assertFailed();
});
