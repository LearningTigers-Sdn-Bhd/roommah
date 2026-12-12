<?php

declare(strict_types=1);

use App\Actions\Rates\ArchiveRatePlan;
use App\Actions\Rates\CopyParentStayDiscounts;
use App\Actions\Rates\CreateDerivedRatePlan;
use App\Actions\Rates\SaveRatePlanDerivation;
use App\Actions\Rates\SaveRatePlanStayDiscounts;
use App\Actions\Rates\SyncRatePlanRoomTypes;
use App\Enums\Catalogues\AgeBandPricing;
use App\Enums\Rates\PricingBasis;
use App\Enums\Rates\RateDerivation;
use App\Enums\Rates\StayDiscountType;
use App\Enums\Staff\DefaultRoleEnum;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Property\PropertyAgeGroup;
use App\Models\Rates\Rate;
use App\Models\Rates\RateOccupancyPrice;
use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanChildPrice;
use App\Models\Rates\RatePlanStayDiscount;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Rates\DerivedRateResolver;
use App\Services\Rates\Pricing\NightPrice;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use App\Services\Rates\RestrictionCheck;
use Brick\Money\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Tests\Support\PropertyTestHelper;

/** @return array{0: User, 1: Property, 2: RatePlan, 3: RoomType} */
function derivedFixture(array $parentAttributes = [], bool $bed = false): array
{
    $property = PropertyTestHelper::createProperty();
    $property->ageGroups()->delete();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $parent = RatePlan::factory()->for($property)->create(['name' => 'Basic Rate', ...$parentAttributes]);
    $roomType = $bed
        ? RoomType::factory()->bed()->for($property)->create(['name' => 'Dorm'])
        : RoomType::factory()->for($property)->create(['name' => 'Deluxe', 'base_occupancy' => 2, 'max_adults' => 6]);
    $parent->roomTypes()->attach($roomType);

    return [$owner, $property, $parent, $roomType];
}

test('restoring a follower rechecks the parent and its room coverage', function (bool $changeParent) {
    [$owner, $property, $parent, $room] = derivedFixture();
    $root = RatePlan::factory()->for($property)->create();
    $root->roomTypes()->attach($room);
    $follower = app(CreateDerivedRatePlan::class)($owner, $parent, 'Member', RateDerivation::Percent, '-10', [$room->id]);
    app(ArchiveRatePlan::class)($owner, $follower);

    if ($changeParent) {
        app(SaveRatePlanDerivation::class)($owner, $parent, $root->id, RateDerivation::Percent, '-5');
    } else {
        $parent->roomTypes()->detach($room);
    }

    $this->actingAs($owner)->postJson(route('settings.rate-plans.restore', [$property->code, $follower->id]))->assertUnprocessable();
    expect($follower->refresh()->archived_at)->not->toBeNull();
})->with([true, false]);

function derivedQuoteTotal(RatePlan $plan, RoomType $roomType, int $adults = 2, array $childAges = [], int $beds = 1, string $arrival = '2026-11-02', string $departure = '2026-11-03'): string
{
    $quote = app(RateQuoteService::class)->quote(new RateQuoteRequest(
        $plan->fresh(),
        $roomType,
        Date::parse($arrival),
        Date::parse($departure),
        $adults,
        $childAges,
        $beds,
    ));

    return $quote->isRefused() ? 'refused:'.$quote->refusal : (string) $quote->total->getAmount();
}

test('derived plan prices live from parent, reflects parent edits immediately, and distinguishes parent vs child restrictions and discounts', function () {
    [$owner, $property, $parent, $roomType] = derivedFixture();
    $rate1 = Rate::factory()->forPlanAndRoom($parent, $roomType)->create(['date' => '2026-11-02', 'amount' => '200.00', 'stop_sell' => true]);
    Rate::factory()->forPlanAndRoom($parent, $roomType)->create(['date' => '2026-11-03', 'amount' => '200.00']);

    // Parent has 50% stay discount — must NOT apply to child.
    RatePlanStayDiscount::factory()->for($parent)->create(['min_nights' => 2, 'discount_type' => StayDiscountType::Percent, 'value' => '50.00', 'from_night' => 1]);

    $child = app(CreateDerivedRatePlan::class)($owner, $parent, 'Member', RateDerivation::Percent, '-10.00', [$roomType->id]);
    expect(derivedQuoteTotal($child, $roomType, departure: '2026-11-04'))->toBe('360.00');

    // Parent price change flows through immediately.
    $rate1->update(['amount' => '220.00']);
    expect(derivedQuoteTotal($child, $roomType, departure: '2026-11-04'))->toBe('378.00');

    // Child owns its restrictions (parent's stop_sell does not block child; child's min_stay does).
    $check = app(RestrictionCheck::class);
    expect($check->violations($property->id, $parent->id, $roomType->id, Date::parse('2026-11-02'), Date::parse('2026-11-03')))->toHaveCount(1)
        ->and($check->violations($property->id, $child->id, $roomType->id, Date::parse('2026-11-02'), Date::parse('2026-11-03')))->toBe([]);

    Rate::factory()->forPlanAndRoom($child, $roomType)->restrictionOnly()->create(['date' => '2026-11-02', 'min_stay' => 3]);
    expect($check->violations($property->id, $child->id, $roomType->id, Date::parse('2026-11-02'), Date::parse('2026-11-04')))->toBe(['Min stay 3 nights.']);

    // Child's own stay discount applies after derivation.
    RatePlanStayDiscount::factory()->for($child)->create(['min_nights' => 2, 'discount_type' => StayDiscountType::Percent, 'value' => '10.00', 'from_night' => 1]);
    // Night 1: 220 * 0.9 = 198.00 -> 10% off = 19.80 -> 178.20; Night 2: 200 * 0.9 = 180.00 -> 10% off = 18.00 -> 162.00; Total = 340.20.
    expect(derivedQuoteTotal($child, $roomType, departure: '2026-11-04'))->toBe('340.20');
});

test('derived resolver rounds percent half up per component, uses basis units for fixed amounts, and consumes base then extra then supplement with zero floor', function () {
    $resolver = app(DerivedRateResolver::class);
    $date = Date::parse('2026-11-02');

    // Percent rounds each component half up: 100.05 * 0.90 = 90.045 -> 90.05, 10.05 * 0.90 = 9.045 -> 9.05, 5.05 * 0.90 = 4.545 -> 4.55.
    $night = NightPrice::of($date, Money::of('100.05', 'MYR'), Money::of('10.05', 'MYR'), Money::of('5.05', 'MYR'));
    $percentPlan = new RatePlan(['derivation' => RateDerivation::Percent, 'derivation_value' => '-10.00']);
    $scaled = $resolver->resolve($night, $percentPlan, 1);

    expect((string) $scaled->base->getAmount())->toBe('90.05')
        ->and((string) $scaled->extra->getAmount())->toBe('9.05')
        ->and((string) $scaled->supplement->getAmount())->toBe('4.55');

    // Fixed reduction consumes base (100) -> extra (40) -> supplement (30) with zero floor.
    $componentNight = NightPrice::of($date, Money::of('100.00', 'MYR'), Money::of('40.00', 'MYR'), Money::of('30.00', 'MYR'));

    // -120 consumes base (100 -> 0) and 20 from extra (40 -> 20), supplement stays 30.
    $drop120 = $resolver->resolve($componentNight, new RatePlan(['derivation' => RateDerivation::Amount, 'derivation_value' => '-120.00']), 1);
    expect([(string) $drop120->base->getAmount(), (string) $drop120->extra->getAmount(), (string) $drop120->supplement->getAmount()])
        ->toBe(['0.00', '20.00', '30.00']);

    // -155 consumes base (100) + extra (40) + 15 from supplement (30 -> 15).
    $drop155 = $resolver->resolve($componentNight, new RatePlan(['derivation' => RateDerivation::Amount, 'derivation_value' => '-155.00']), 1);
    expect([(string) $drop155->base->getAmount(), (string) $drop155->extra->getAmount(), (string) $drop155->supplement->getAmount()])
        ->toBe(['0.00', '0.00', '15.00']);

    // -500 floors all components at 0.00.
    $drop500 = $resolver->resolve($componentNight, new RatePlan(['derivation' => RateDerivation::Amount, 'derivation_value' => '-500.00']), 1);
    expect([(string) $drop500->base->getAmount(), (string) $drop500->extra->getAmount(), (string) $drop500->supplement->getAmount()])
        ->toBe(['0.00', '0.00', '0.00']);

    // Fixed adjustment multiplies by basis units (PerGuest: 2 adults + 1 child = 3 units -> +10 * 3 = +30).
    [$owner, $property, $guestParent, $guestRoom] = derivedFixture(['pricing_basis' => PricingBasis::PerGuest]);
    $childBand = PropertyAgeGroup::factory()->for($property)->create(['label' => 'Child', 'min_age' => 4, 'max_age' => 11]);
    RatePlanChildPrice::factory()->for($guestParent)->for($childBand, 'ageGroup')->create(['pricing' => AgeBandPricing::Fixed, 'value' => '40.00']);
    Rate::factory()->forPlanAndRoom($guestParent, $guestRoom)->create(['date' => '2026-11-02', 'amount' => '100.00']);

    $guestDerived = app(CreateDerivedRatePlan::class)($owner, $guestParent, 'Plus Ten', RateDerivation::Amount, '10.00', [$guestRoom->id]);
    // Parent: 2*100 + 40 = 240. +10 * 3 guests = 270.00.
    expect(derivedQuoteTotal($guestDerived, $guestRoom, adults: 2, childAges: [6]))->toBe('270.00');
});

test('derivation enforces one-level depth, blocks self-links, chains, reciprocal cycles, wrong basis, and preserves archive/unlink guards', function () {
    [$owner, $property, $parent, $roomType] = derivedFixture();
    $secondRoom = RoomType::factory()->for($property)->create(['name' => 'Suite']);
    $parent->roomTypes()->attach($secondRoom);

    $other = RatePlan::factory()->for($property)->create(['name' => 'Corporate']);
    $other->roomTypes()->attach([$roomType->id, $secondRoom->id]);

    $ownRate = Rate::factory()->forPlanAndRoom($other, $roomType)->create(['date' => '2026-11-02', 'amount' => '150.00', 'min_stay' => 2]);
    RateOccupancyPrice::factory()->for($ownRate)->create(['adults' => 1, 'amount' => '120.00']);

    // Self-link refused.
    expect(fn () => app(SaveRatePlanDerivation::class)($owner, $other, $other->id, RateDerivation::Percent, '-10'))->toThrow(ActionRefused::class);

    // Wrong pricing basis refused.
    $perGuest = RatePlan::factory()->for($property)->perGuest()->create();
    $perGuest->roomTypes()->attach([$roomType->id, $secondRoom->id]);
    expect(fn () => app(SaveRatePlanDerivation::class)($owner, $other, $perGuest->id, RateDerivation::Percent, '-10'))->toThrow(ActionRefused::class);

    // Parent missing a room type refused.
    $partial = RatePlan::factory()->for($property)->create();
    $partial->roomTypes()->attach($roomType);
    expect(fn () => app(SaveRatePlanDerivation::class)($owner, $other, $partial->id, RateDerivation::Percent, '-10'))->toThrow(ActionRefused::class);

    // Link Corporate -> Basic Rate clears own prices and keeps restrictions.
    app(SaveRatePlanDerivation::class)($owner, $other, $parent->id, RateDerivation::Percent, '-15');
    expect($other->refresh()->parent_rate_plan_id)->toBe($parent->id)
        ->and($ownRate->refresh()->amount)->toBeNull()
        ->and($ownRate->min_stay)->toBe(2)
        ->and($ownRate->occupancyPrices()->count())->toBe(0);

    // Reciprocal link Basic Rate -> Corporate refused (prevents cycle!).
    expect(fn () => app(SaveRatePlanDerivation::class)($owner, $parent, $other->id, RateDerivation::Percent, '-10'))->toThrow(ActionRefused::class);

    // Chain Third -> Corporate refused (one level only!).
    $third = RatePlan::factory()->for($property)->create(['name' => 'Third']);
    $third->roomTypes()->attach($roomType);
    expect(fn () => app(SaveRatePlanDerivation::class)($owner, $third, $other->id, RateDerivation::Percent, '-5'))->toThrow(ActionRefused::class);

    // Archive and unlink guards on parent with active follower.
    expect(fn () => app(ArchiveRatePlan::class)($owner, $parent))->toThrow(ActionRefused::class);
    expect(fn () => app(SyncRatePlanRoomTypes::class)($owner, $parent, [$secondRoom->id]))->toThrow(ActionRefused::class);
});

test('stay discounts apply longest qualifying rule, from_night, per-room vs per-unit, zero floor, and copy from parent', function () {
    [$owner, $property, $plan, $roomType] = derivedFixture(['pricing_basis' => PricingBasis::PerGuest]);
    foreach (['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06'] as $date) {
        Rate::factory()->forPlanAndRoom($plan, $roomType)->create(['date' => $date, 'amount' => '625.00']);
    }

    // Per-guest 2 adults = 1250/night; 3 nights with 2+ nights RM200 off from night 2:
    // Per guest (2 units): 1250 + 850 + 850 = 2950.00.
    app(SaveRatePlanStayDiscounts::class)($owner, $plan, [
        ['min_nights' => 2, 'discount_type' => 'amount', 'value' => '200.00', 'per_room' => false, 'from_night' => 2],
    ]);
    expect(derivedQuoteTotal($plan, $roomType, adults: 2, departure: '2026-11-05'))->toBe('2950.00');

    // Per room (1 unit): 1250 + 1050 + 1050 = 3350.00.
    app(SaveRatePlanStayDiscounts::class)($owner, $plan, [
        ['min_nights' => 2, 'discount_type' => 'amount', 'value' => '200.00', 'per_room' => true, 'from_night' => 2],
        ['min_nights' => 4, 'discount_type' => 'percent', 'value' => '20.00', 'per_room' => false, 'from_night' => 1],
    ]);
    expect(derivedQuoteTotal($plan, $roomType, adults: 2, departure: '2026-11-05'))->toBe('3350.00')
        // 5 nights qualifies for 4+ nights 20% off from night 1: 5 * 1250 * 0.8 = 5000.00.
        ->and(derivedQuoteTotal($plan, $roomType, adults: 2, departure: '2026-11-07'))->toBe('5000.00')
        // 1 night gets no discount: 1250.00.
        ->and(derivedQuoteTotal($plan, $roomType, adults: 2, departure: '2026-11-03'))->toBe('1250.00');

    // Copy parent stay discounts onto derived plan independently.
    $child = app(CreateDerivedRatePlan::class)($owner, $plan, 'VIP', RateDerivation::Percent, '-10.00', [$roomType->id]);
    app(CopyParentStayDiscounts::class)($owner, $child);
    expect($child->stayDiscounts()->count())->toBe(2);

    // Zero floor on huge amount discount.
    app(SaveRatePlanStayDiscounts::class)($owner, $child, [
        ['min_nights' => 2, 'discount_type' => 'amount', 'value' => '9999.00', 'per_room' => true, 'from_night' => 1],
    ]);
    expect(derivedQuoteTotal($child, $roomType, adults: 2, departure: '2026-11-04'))->toBe('0.00');
});

test('derivation and stay-discount routes enforce permissions, property scope, malformed inputs, and DB checks', function () {
    [$owner, $property, $parent, $roomType] = derivedFixture();
    $child = RatePlan::factory()->for($property)->create(['name' => 'Child']);
    $child->roomTypes()->attach($roomType);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    [, , $foreign] = derivedFixture();

    // Missing permission -> 403.
    $this->actingAs($frontDesk)->put(route('settings.rate-plans.pricing.derivation.update', [$property->code, $child->id]), ['parent_rate_plan_id' => null])->assertForbidden();
    $this->post(route('settings.rate-plans.derived.store', [$property->code, $parent->id]), ['name' => 'X'])->assertForbidden();
    $this->get(route('settings.rate-plans.discounts.edit', [$property->code, $parent->id]))->assertForbidden();
    $this->put(route('settings.rate-plans.discounts.update', [$property->code, $parent->id]), ['discounts' => []])->assertForbidden();
    $this->post(route('settings.rate-plans.discounts.copy', [$property->code, $child->id]))->assertForbidden();

    // Foreign plan -> 404.
    $this->actingAs($owner)->put(route('settings.rate-plans.pricing.derivation.update', [$property->code, $foreign->id]), ['parent_rate_plan_id' => null])->assertNotFound();
    $this->post(route('settings.rate-plans.derived.store', [$property->code, $foreign->id]), ['name' => 'X'])->assertNotFound();
    $this->get(route('settings.rate-plans.discounts.edit', [$property->code, $foreign->id]))->assertNotFound();

    // Malformed / oversized IDs, arrays in text fields, and 1e99999999 amounts -> field errors, never 500.
    $this->put(route('settings.rate-plans.pricing.derivation.update', [$property->code, $child->id]), [
        'parent_rate_plan_id' => '99999999999999999999',
        'derivation' => 'amount',
        'direction' => 'down',
        'value' => '1e99999999',
    ])->assertSessionHasErrors(['parent_rate_plan_id', 'value']);

    $this->post(route('settings.rate-plans.derived.store', [$property->code, $parent->id]), [
        'name' => ['bad'],
        'derivation' => 'percent',
        'direction' => 'down',
        'value' => '1e99999999',
        'room_type_ids' => ['99999999999999999999'],
    ])->assertSessionHasErrors(['name', 'value', 'room_type_ids.0']);

    $this->put(route('settings.rate-plans.discounts.update', [$property->code, $parent->id]), [
        'discounts' => [[
            'min_nights' => 3,
            'discount_type' => 'amount',
            'value' => '1e99999999',
            'from_night' => 4,
        ]],
    ])->assertSessionHasErrors(['discounts.0.value', 'discounts.0.from_night']);

    // DB constraints reject self-parent, min_nights < 2, from_night > min_nights, and percent > 100.
    expect(fn () => DB::transaction(fn () => $child->forceFill(['parent_rate_plan_id' => $child->id, 'derivation' => 'percent', 'derivation_value' => '-5'])->save()))
        ->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => RatePlanStayDiscount::factory()->for($parent)->create(['min_nights' => 1, 'from_night' => 1])))
        ->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => RatePlanStayDiscount::factory()->for($parent)->create(['min_nights' => 3, 'from_night' => 4])))
        ->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => RatePlanStayDiscount::factory()->for($parent)->create(['min_nights' => 3, 'discount_type' => StayDiscountType::Percent, 'value' => '101.00'])))
        ->toThrow(QueryException::class);
});
