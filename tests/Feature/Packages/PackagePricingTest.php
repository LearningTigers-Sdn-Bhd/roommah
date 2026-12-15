<?php

declare(strict_types=1);

use App\Enums\Rates\PackageUnit;
use App\Enums\Rates\RateDerivation;
use App\Features\Packages;
use App\Models\Property\PropertyAgeGroup;
use App\Models\Rates\PackagePrice;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use Carbon\CarbonImmutable;
use Laravel\Pennant\Feature;
use Tests\Support\PropertyTestHelper;

it('charges every child and only adults above base occupancy once per room stay', function (int $adults, array $ages, string $total): void {
    $property = PropertyTestHelper::createProperty();
    Feature::for($property)->activate(Packages::class);
    $property->ageGroups()->delete();
    PropertyAgeGroup::factory()->for($property)->create(['min_age' => 0, 'max_age' => 12]);
    $plan = RatePlan::factory()->for($property)->package(3, PackageUnit::PerRoom)->create(['extra_child_amount' => '40.00', 'extra_adult_amount' => '80.00']);
    $room = RoomType::factory()->for($property)->create(['base_occupancy' => 2, 'max_adults' => 4]);
    $plan->roomTypes()->attach($room);
    PackagePrice::factory()->create(['property_id' => $property->id, 'rate_plan_id' => $plan->id, 'room_type_id' => $room->id, 'amount' => '600.00']);
    $start = CarbonImmutable::parse('2026-12-02');
    $quote = app(RateQuoteService::class)->quote(new RateQuoteRequest($plan, $room, $start, $start->addDays(3), $adults, $ages));
    expect((string) $quote->total?->getAmount())->toBe($total);
})->with([[1, [8], '640.00'], [3, [6, 8], '760.00']]);

it('applies the derived percentage to the parent day tour price', function (): void {
    $property = PropertyTestHelper::createProperty();
    Feature::for($property)->activate(Packages::class);
    $parent = RatePlan::factory()->for($property)->package(0)->create();
    $plan = RatePlan::factory()->for($property)->package(0)->create([
        'parent_rate_plan_id' => $parent->id, 'derivation' => RateDerivation::Percent, 'derivation_value' => '-10.00',
    ]);
    PackagePrice::factory()->create(['property_id' => $property->id, 'rate_plan_id' => $parent->id, 'room_type_id' => null, 'amount' => '600.00']);
    $quote = app(RateQuoteService::class)->dayTour($plan, CarbonImmutable::parse('2026-12-02'), 1, []);
    expect((string) $quote->total?->getAmount())->toBe('540.00');
});
