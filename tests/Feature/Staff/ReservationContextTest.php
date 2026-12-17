<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Transportation\TransportMode;
use App\Features\Facilities;
use App\Features\Meals;
use App\Features\SelfCheckIn;
use App\Features\Transportation;
use App\Features\UnitOwners;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Support\PropertyTestHelper;

test('staff pages share property currency, currency decimals, and module feature flags', function (): void {
    $property = PropertyTestHelper::createProperty(live: true);
    $property->settings()->update(['currency' => 'JPY']);
    $staff = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);

    Feature::for($property)->activate(Facilities::class);
    Feature::for($property)->activate(Meals::class);
    Feature::for($property)->activate(SelfCheckIn::class);
    Feature::for($property)->activate(Transportation::class, [TransportMode::Boat->value]);
    Feature::for($property)->activate(UnitOwners::class);

    $this->actingAs($staff)
        ->get(route('property.dashboard', ['property' => $property]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('propertyCurrency', 'JPY')
            ->where('currencyDecimals', 0)
            ->where('propertyFeatures.facilities', true)
            ->where('propertyFeatures.transportation', true)
            ->where('propertyFeatures.boat', true)
            ->where('propertyFeatures.road', false)
            ->where('propertyFeatures.meals', true)
            ->where('propertyFeatures.packages', false)
            ->where('propertyFeatures.aiAssistant', false)
            ->where('propertyFeatures.selfCheckIn', true)
            ->where('propertyFeatures.unitOwners', true)
            ->where('propertyFeatures.bookingWebsite', false)
            ->where('propertyFeatures.doorLocks', false));
});

test('non-property pages share null property currency, decimals, and module flags', function (): void {
    $property = PropertyTestHelper::createProperty(live: true);
    $staff = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);

    $this->actingAs($staff)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('propertyCurrency', null)
            ->where('currencyDecimals', null)
            ->where('propertyFeatures', null));
});
