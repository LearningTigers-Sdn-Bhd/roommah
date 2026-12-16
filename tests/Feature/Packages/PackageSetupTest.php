<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Features\Packages;
use App\Models\Catalogues\ChargeItem;
use App\Models\Property\PropertyAgeGroup;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Tests\Support\PropertyTestHelper;

it('protects package setup by property, feature and permission', function (string $method): void {
    $property = PropertyTestHelper::createProperty();
    $plan = RatePlan::factory()->for($property)->package()->create();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $path = "/p/$property->code/settings/rate-plans/";
    $url = $path.$plan->id.'/package';
    $this->actingAs($owner)->{$method}($url)->assertNotFound();
    Feature::for($property)->activate(Packages::class);
    $other = RatePlan::factory()->package()->create();
    $this->actingAs($owner)->{$method}($path.$other->id.'/package')->assertNotFound();
    $this->actingAs(PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping))->{$method}($url)->assertForbidden();
})->with(['get', 'put']);

it('saves a child override and a first night inclusion and rejects overlapping tiers atomically', function (): void {
    $property = PropertyTestHelper::createProperty();
    Feature::for($property)->activate(Packages::class);
    $property->ageGroups()->delete();
    $group = PropertyAgeGroup::factory()->for($property)->create(['min_age' => 0, 'max_age' => 12]);
    $room = RoomType::factory()->for($property)->create();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $path = "/p/$property->code/settings/rate-plans";
    $this->actingAs($owner)->post($path, ['name' => 'Island', 'pricing_basis' => 'package', 'fixed_nights' => 2, 'package_unit' => 'per_guest', 'room_type_ids' => [$room->id]])->assertSessionHasNoErrors();
    $plan = $property->ratePlans()->packages()->sole();
    $this->get($path.'/'.$plan->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('ratePlanSwitch.0.usesChildPrices', true));
    $url = $path.'/'.$plan->id.'/package';
    $price = ['room_type_id' => $room->id, 'arrival_from' => '2026-12-01', 'arrival_to' => '2026-12-31', 'amount' => '100.00', 'children' => [['property_age_group_id' => $group->id, 'amount' => '10.01']]];
    $item = ChargeItem::factory()->for($property)->create();
    $inclusion = ['charge_item_id' => $item->id, 'charging_unit' => 'per_stay', 'quantity' => 1, 'allocated_amount' => '60.00', 'starts_on' => 'arrival_day', 'ends_on' => 'departure_day'];
    $this->put($url, ['prices' => [$price], 'inclusions' => [$inclusion]])->assertSessionHasNoErrors();
    $this->put($url, ['prices' => [$price, $price]])->assertSessionHasErrors('prices');
    $this->get($url)->assertOk()->assertJsonCount(1, 'prices')->assertJsonPath('rooms.0.id', $room->id)->assertJsonPath('ages.0.id', $group->id)->assertJsonPath('seller.id', $property->id);
    $start = CarbonImmutable::parse('2026-12-02');
    $quote = app(RateQuoteService::class)->quote(new RateQuoteRequest($plan, $room, $start, $start->addDays(2), 1, [8]));
    expect((string) $quote->total?->getAmount())->toBe('110.01')
        ->and((string) $quote->nights[0]->net()->getAmount())->toBe('85.01')
        ->and((string) $quote->nights[1]->net()->getAmount())->toBe('25.00');
});
