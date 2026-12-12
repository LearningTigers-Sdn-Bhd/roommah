<?php

declare(strict_types=1);

use App\Actions\Property\CreateProperty;
use App\Actions\Rates\ArchiveRatePlan;
use App\Actions\Rates\ReconcileRoomTypeRatePlans;
use App\Actions\Rates\ReorderRatePlans;
use App\Actions\Rates\SeedRatePlans;
use App\Actions\Rates\SyncRatePlanRoomTypes;
use App\Enums\Property\PropertyType;
use App\Enums\Rates\EarlyDeparturePolicy;
use App\Enums\Rates\PricingBasis;
use App\Enums\Rates\RateDerivation;
use App\Enums\Staff\DefaultRoleEnum;
use App\Exceptions\ActionRefused;
use App\Features\BedRoomTypes;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Support\PropertyTestHelper;

/** @return array{0: User, 1: Property} */
function ratePlanOwner(): array
{
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    return [$owner, $property];
}

test('creating a property seeds Basic Rate and SeedRatePlans links active room-sold room types idempotently', function () {
    $admin = User::factory()->create();
    $created = app(CreateProperty::class)($admin, 'Seaside Lodge', PropertyType::Hotel, 'MY');

    expect($created->ratePlans()->sole()->name)->toBe('Basic Rate')
        ->and($created->ratePlans()->sole()->pricing_basis)->toBe(PricingBasis::PerRoom);

    $property = PropertyTestHelper::createProperty();
    $room = RoomType::factory()->for($property)->create();
    $bed = RoomType::factory()->for($property)->bed()->create();
    $archived = RoomType::factory()->for($property)->archived()->create();

    app(SeedRatePlans::class)($property);
    app(SeedRatePlans::class)($property);

    $plan = $property->ratePlans()->sole();

    expect($plan->name)->toBe('Basic Rate')
        ->and($plan->roomTypes()->pluck('room_types.id')->all())->toBe([$room->id])
        ->and($bed->ratePlans()->count())->toBe(0)
        ->and($archived->ratePlans()->count())->toBe(0);
});

test('the list shows active plans in position order then archived ones and respects BedRoomTypes', function () {
    [$owner, $property] = ratePlanOwner();
    $deluxe = RoomType::factory()->for($property)->create(['name' => 'Deluxe', 'position' => 1]);
    RatePlan::factory()->for($property)->archived()->create(['name' => 'Old', 'position' => 1]);
    RatePlan::factory()->for($property)->perGuest()->create(['name' => 'Second', 'position' => 3]);
    $first = RatePlan::factory()->for($property)->create(['name' => 'First', 'position' => 2]);
    $first->roomTypes()->attach($deluxe);
    RatePlan::factory()->create(['name' => 'Other property']);

    $this->actingAs($owner)
        ->get(route('settings.rate-plans.index', $property->code))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/rate-plans/index')
            ->where('ratePlans', fn ($plans) => collect($plans)->pluck('name')->all() === ['First', 'Second', 'Old'])
            ->where('ratePlans.0.roomTypeNames', ['Deluxe'])
            ->where('ratePlans.2.archived', true)
            ->where('pricingBases', fn ($bases) => collect($bases)->pluck('value')->all() === ['per_room', 'per_guest', 'day_use']));

    $this->post(route('settings.rate-plans.store', $property->code), [
        'name' => 'Dorm bed',
        'pricing_basis' => 'per_bed',
    ])->assertSessionHasErrors('pricing_basis');

    Feature::for($property)->activate(BedRoomTypes::class);

    $this->get(route('settings.rate-plans.index', $property->code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('pricingBases', fn ($bases) => collect($bases)->pluck('value')->contains('per_bed')));

    $this->post(route('settings.rate-plans.store', $property->code), [
        'name' => 'Dorm bed',
        'pricing_basis' => 'per_bed',
    ])->assertSessionHasNoErrors();

    expect(RatePlan::query()->where('name', 'Dorm bed')->sole()->pricing_basis)->toBe(PricingBasis::PerBed);
});

test('owners create a plan with or without room types and redirect to the right tab', function () {
    [$owner, $property] = ratePlanOwner();
    $deluxe = RoomType::factory()->for($property)->create();
    RatePlan::factory()->for($property)->create(['position' => 4]);

    $this->actingAs($owner)
        ->post(route('settings.rate-plans.store', $property->code), [
            'name' => ' Breakfast ',
            'pricing_basis' => 'per_room',
        ])
        ->assertRedirect();

    $breakfast = RatePlan::query()->where('name', 'Breakfast')->sole();
    expect($breakfast->position)->toBe(5)
        ->and($breakfast->roomTypes()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'rate_plan.created')->count())->toBe(1);

    $response = $this->post(route('settings.rate-plans.store', $property->code), [
        'name' => 'Half Board',
        'pricing_basis' => 'per_guest',
        'room_type_ids' => [$deluxe->id],
    ]);

    $halfBoard = RatePlan::query()->where('name', 'Half Board')->sole();
    $response->assertRedirect(route('settings.rate-plans.edit', [$property->code, $halfBoard->id]));
    expect($halfBoard->roomTypes()->pluck('room_types.id')->all())->toBe([$deluxe->id]);
});

test('plan creation validates names, bases, day use hours, and room types', function (array $payload, string $field) {
    [$owner, $property] = ratePlanOwner();
    RatePlan::factory()->for($property)->create(['name' => 'Basic Rate']);
    $bed = RoomType::factory()->for($property)->bed()->create();
    $archived = RoomType::factory()->for($property)->archived()->create();
    $other = RoomType::factory()->create();

    $payload = array_map(static fn (mixed $v) => match ($v) {
        '__bed__' => [$bed->id],
        '__archived__' => [$archived->id],
        '__other__' => [$other->id],
        default => $v,
    }, $payload);

    $this->actingAs($owner)
        ->post(route('settings.rate-plans.store', $property->code), $payload)
        ->assertSessionHasErrors($field);

    expect($property->ratePlans()->count())->toBe(1);
})->with([
    'missing name' => [['name' => '', 'pricing_basis' => 'per_room'], 'name'],
    'duplicate active name ignoring case' => [['name' => 'basic RATE', 'pricing_basis' => 'per_room'], 'name'],
    'unknown basis' => [['name' => 'X', 'pricing_basis' => 'per_night'], 'pricing_basis'],
    'day use min below 1' => [['name' => 'DU', 'pricing_basis' => 'day_use', 'day_use_min_hours' => 0, 'day_use_max_hours' => 4], 'day_use_min_hours'],
    'day use max above 24' => [['name' => 'DU', 'pricing_basis' => 'day_use', 'day_use_min_hours' => 1, 'day_use_max_hours' => 25], 'day_use_max_hours'],
    'day use max below min' => [['name' => 'DU', 'pricing_basis' => 'day_use', 'day_use_min_hours' => 5, 'day_use_max_hours' => 3], 'day_use_max_hours'],
    'bed room type on room plan' => [['name' => 'X', 'pricing_basis' => 'per_room', 'room_type_ids' => '__bed__'], 'room_type_ids'],
    'archived room type' => [['name' => 'X', 'pricing_basis' => 'per_room', 'room_type_ids' => '__archived__'], 'room_type_ids'],
    'other property room type' => [['name' => 'X', 'pricing_basis' => 'per_room', 'room_type_ids' => '__other__'], 'room_type_ids'],
]);

test('editing a plan saves details, cancellation terms, arrival weekdays, room limits, and day use window', function () {
    [$owner, $property] = ratePlanOwner();
    $plan = RatePlan::factory()->for($property)->create(['name' => 'Basic Rate']);
    $group = RatePlan::factory()->for($property)->create(['name' => 'Group Rate', 'min_rooms' => 5]);
    $dayUse = RatePlan::factory()->for($property)->dayUse(2, 6)->create(['name' => 'Day Use']);

    $this->actingAs($owner)
        ->put(route('settings.rate-plans.update', [$property->code, $plan->id]), [
            'name' => 'Room Only',
            'description' => 'No meals',
            'extra_adult_amount' => '30.00',
            'extra_child_amount' => '15.50',
            'early_departure_policy' => EarlyDeparturePolicy::ChargeUsedNights->value,
            'is_complimentary' => true,
            'min_rooms' => 1,
            'max_rooms' => 4,
            'group_rate_plan_id' => $group->id,
            'arrival_weekdays' => ['friday', 'saturday'],
        ])
        ->assertSessionHasNoErrors();

    $plan->refresh();
    expect($plan->name)->toBe('Room Only')
        ->and($plan->description)->toBe('No meals')
        ->and($plan->extra_adult_amount)->toBe('30.00')
        ->and($plan->extra_child_amount)->toBe('15.50')
        ->and($plan->early_departure_policy)->toBe(EarlyDeparturePolicy::ChargeUsedNights)
        ->and($plan->is_complimentary)->toBeTrue()
        ->and($plan->min_rooms)->toBe(1)
        ->and($plan->max_rooms)->toBe(4)
        ->and($plan->group_rate_plan_id)->toBe($group->id)
        ->and($plan->arrivalWeekdays()->pluck('weekday')->map->value->sort()->values()->all())->toBe(['friday', 'saturday']);

    // Clearing arrival weekdays allows any weekday.
    $this->put(route('settings.rate-plans.update', [$property->code, $plan->id]), [
        'name' => 'Room Only',
        'extra_adult_amount' => '30.00',
        'extra_child_amount' => '15.50',
        'arrival_weekdays' => [],
    ])->assertSessionHasNoErrors();

    expect($plan->arrivalWeekdays()->count())->toBe(0);

    // Day use window save and validation.
    $this->put(route('settings.rate-plans.update', [$property->code, $dayUse->id]), [
        'name' => 'Day Use',
        'day_use_min_hours' => 3,
        'day_use_max_hours' => 8,
        'day_use_from' => '08:00',
        'day_use_until' => '18:00',
    ])->assertSessionHasNoErrors();

    expect(substr((string) $dayUse->refresh()->day_use_from, 0, 5))->toBe('08:00')
        ->and(substr((string) $dayUse->day_use_until, 0, 5))->toBe('18:00');

    $this->put(route('settings.rate-plans.update', [$property->code, $dayUse->id]), [
        'name' => 'Day Use',
        'day_use_min_hours' => 4,
        'day_use_max_hours' => 6,
        'day_use_from' => '08:00',
        'day_use_until' => '11:00',
    ])->assertSessionHasErrors('day_use_until');
});

test('arrival weekday validation rejects invalid and duplicate weekdays and preserves previous values', function () {
    [$owner, $property] = ratePlanOwner();
    $plan = RatePlan::factory()->for($property)->create(['name' => 'Weekend']);
    $plan->arrivalWeekdays()->create(['weekday' => 'friday']);

    $base = ['name' => 'Weekend', 'extra_adult_amount' => '0', 'extra_child_amount' => '0'];

    $this->actingAs($owner)
        ->put(route('settings.rate-plans.update', [$property->code, $plan->id]), [
            ...$base,
            'arrival_weekdays' => ['funday'],
        ])
        ->assertSessionHasErrors('arrival_weekdays.0');

    $this->put(route('settings.rate-plans.update', [$property->code, $plan->id]), [
        ...$base,
        'arrival_weekdays' => ['monday', 'monday'],
    ])->assertSessionHasErrors('arrival_weekdays.0');

    expect($plan->arrivalWeekdays()->pluck('weekday')->map->value->all())->toBe(['friday']);
});

test('unlinking or archiving the last active nightly plan covering a room type is refused and preserves links', function () {
    [$owner, $property] = ratePlanOwner();
    $deluxe = RoomType::factory()->for($property)->create(['name' => 'Deluxe']);
    $basic = RatePlan::factory()->for($property)->create(['name' => 'Basic']);
    $dayUse = RatePlan::factory()->for($property)->dayUse()->create(['name' => 'Day Use']);
    $archived = RatePlan::factory()->for($property)->archived()->create(['name' => 'Old']);
    $basic->roomTypes()->attach($deluxe);
    $dayUse->roomTypes()->attach($deluxe);
    $archived->roomTypes()->attach($deluxe);

    expect(fn () => app(SyncRatePlanRoomTypes::class)($owner, $basic, []))
        ->toThrow(ActionRefused::class, 'Deluxe would have no rate plan. Link another plan first.');

    expect(fn () => app(ArchiveRatePlan::class)($owner, $basic))
        ->toThrow(ActionRefused::class, 'Deluxe would have no rate plan. Link another plan first.');

    expect($basic->roomTypes()->pluck('room_types.id')->all())->toBe([$deluxe->id])
        ->and($basic->refresh()->archived_at)->toBeNull();

    // Archiving a DayUse plan is allowed even when it shares the room type.
    $this->actingAs($owner)
        ->post(route('settings.rate-plans.archive', [$property->code, $dayUse->id]))
        ->assertRedirect();

    expect($dayUse->refresh()->archived_at)->not->toBeNull();

    // Once another active nightly plan covers Deluxe, Basic can be unlinked and archived.
    $second = RatePlan::factory()->for($property)->create(['name' => 'Second']);
    $second->roomTypes()->attach($deluxe);

    $this->put(route('settings.rate-plans.room-types.update', [$property->code, $basic->id]), [
        'room_type_ids' => [],
    ])->assertSessionHasNoErrors();

    expect($basic->roomTypes()->count())->toBe(0);

    $this->post(route('settings.rate-plans.archive', [$property->code, $basic->id]))->assertRedirect();
    expect($basic->refresh()->archived_at)->not->toBeNull();
});

test('archiving, restoring, and reordering enforce guards and preserve order on failure', function () {
    [$owner, $property] = ratePlanOwner();
    $a = RatePlan::factory()->for($property)->create(['name' => 'Alpha', 'position' => 1]);
    $b = RatePlan::factory()->for($property)->create(['name' => 'Beta', 'position' => 2]);
    $theirs = RatePlan::factory()->create();

    // Reorder succeeds.
    $this->actingAs($owner)
        ->put(route('settings.rate-plans.reorder', $property->code), ['order' => [$b->id, $a->id]])
        ->assertSessionHasNoErrors();

    expect($b->refresh()->position)->toBe(1)->and($a->refresh()->position)->toBe(2);

    // Failed reorder with foreign or incomplete list preserves old order.
    expect(fn () => app(ReorderRatePlans::class)($property, $owner, [$a->id, $theirs->id]))
        ->toThrow(ActionRefused::class);
    expect(fn () => app(ReorderRatePlans::class)($property, $owner, [$a->id]))
        ->toThrow(ActionRefused::class);

    expect($b->refresh()->position)->toBe(1)->and($a->refresh()->position)->toBe(2);

    // Parent with active follower cannot be archived.
    $child = RatePlan::factory()->for($property)->derivedFrom($a, RateDerivation::Percent, '-10.00')->create(['name' => 'Member']);
    expect(fn () => app(ArchiveRatePlan::class)($owner, $a))
        ->toThrow(ActionRefused::class, 'Member follow this plan.');

    // Archive child, then archive parent, then refuse restoring child while parent is archived.
    $this->post(route('settings.rate-plans.archive', [$property->code, $child->id]))->assertRedirect();
    $this->post(route('settings.rate-plans.archive', [$property->code, $a->id]))->assertRedirect();
    $this->post(route('settings.rate-plans.restore', [$property->code, $child->id]))->assertRedirect();

    expect($child->refresh()->archived_at)->not->toBeNull();

    // Reuse archived name, then refuse restoring the archived plan with that name.
    $this->post(route('settings.rate-plans.store', $property->code), [
        'name' => 'alpha',
        'pricing_basis' => 'per_room',
    ])->assertSessionHasNoErrors();

    $this->post(route('settings.rate-plans.restore', [$property->code, $a->id]))->assertRedirect();
    expect($a->refresh()->archived_at)->not->toBeNull();
});

test('room type creation, sell unit change, and restore reconcile rate plan links automatically', function () {
    [$owner, $property] = ratePlanOwner();
    Feature::for($property)->activate(BedRoomTypes::class);
    RatePlan::factory()->for($property)->archived()->create(['position' => 1]);
    RatePlan::factory()->for($property)->dayUse()->create(['position' => 2]);
    $perBed = RatePlan::factory()->for($property)->perBed()->create(['position' => 3]);
    $perRoom = RatePlan::factory()->for($property)->create(['position' => 4]);
    RatePlan::factory()->for($property)->derivedFrom($perRoom, RateDerivation::Percent, '-10')->create(['position' => 0]);

    $this->actingAs($owner)
        ->post(route('rooms.room-types.store', $property->code), [
            'name' => 'Deluxe',
            'sell_unit' => 'room',
            'max_adults' => 2,
            'max_children' => 0,
            'base_occupancy' => 2,
        ])
        ->assertSessionHasNoErrors();

    $deluxe = RoomType::query()->where('property_id', $property->id)->where('name', 'Deluxe')->sole();
    expect($perRoom->roomTypes()->pluck('room_types.id')->all())->toBe([$deluxe->id]);

    // Switching sell_unit to bed detaches PerRoom and attaches PerBed.
    $this->put(route('rooms.room-types.update', [$property->code, $deluxe->id]), [
        'name' => 'Deluxe',
        'sell_unit' => 'bed',
        'max_adults' => 1,
        'max_children' => 0,
        'base_occupancy' => 1,
    ])->assertSessionHasNoErrors();

    expect($perRoom->roomTypes()->count())->toBe(0)
        ->and($perBed->roomTypes()->pluck('room_types.id')->all())->toBe([$deluxe->id]);

    // Restoring an unlinked archived room type links it to the first fitting active nightly plan.
    $archivedRoom = RoomType::factory()->for($property)->archived()->create(['name' => 'Villa']);
    $this->post(route('rooms.room-types.restore', [$property->code, $archivedRoom->id]))->assertRedirect();

    expect($perRoom->roomTypes()->pluck('room_types.id')->all())->toBe([$archivedRoom->id]);

    // Reconcile ignores day use plans when no nightly plan fits.
    $dayUseOnlyProperty = PropertyTestHelper::createProperty();
    RatePlan::factory()->for($dayUseOnlyProperty)->dayUse()->create(['position' => 1]);
    $unlinked = RoomType::factory()->for($dayUseOnlyProperty)->create();
    app(ReconcileRoomTypeRatePlans::class)($unlinked);

    expect($unlinked->ratePlans()->count())->toBe(0);
});

test('database constraints reject invalid basis, negative amounts, day use bounds, and bad weekdays', function () {
    $property = PropertyTestHelper::createProperty();
    $plan = RatePlan::factory()->for($property)->create();
    $dayUse = RatePlan::factory()->for($property)->dayUse()->create();

    expect(fn () => DB::table('rate_plans')->where('id', $plan->id)->update(['pricing_basis' => 'per_night']))
        ->toThrow(QueryException::class);
    expect(fn () => RatePlan::factory()->for($property)->create(['single_supplement' => '-1.00']))
        ->toThrow(QueryException::class);
    expect(fn () => RatePlan::factory()->for($property)->create(['day_use_min_hours' => 2]))
        ->toThrow(QueryException::class);
    expect(fn () => DB::table('rate_plans')->where('id', $dayUse->id)->update(['day_use_max_hours' => 25]))
        ->toThrow(QueryException::class);
    expect(fn () => DB::table('rate_plan_arrival_weekdays')->insert([
        'rate_plan_id' => $plan->id,
        'weekday' => 'funday',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

test('routes enforce settings.manage, property scoping, and malformed input hygiene', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $plan = RatePlan::factory()->for($property)->create(['name' => 'Mine']);

    $otherProperty = PropertyTestHelper::createProperty();
    $theirs = RatePlan::factory()->for($otherProperty)->create(['name' => 'Theirs']);

    // Missing permission -> 403.
    $this->actingAs($frontDesk)->get(route('settings.rate-plans.index', $property->code))->assertForbidden();
    $this->post(route('settings.rate-plans.store', $property->code), ['name' => 'X', 'pricing_basis' => 'per_room'])->assertForbidden();
    $this->get(route('settings.rate-plans.edit', [$property->code, $plan->id]))->assertForbidden();
    $this->put(route('settings.rate-plans.update', [$property->code, $plan->id]), ['name' => 'X'])->assertForbidden();
    $this->put(route('settings.rate-plans.reorder', $property->code), ['order' => [$plan->id]])->assertForbidden();
    $this->post(route('settings.rate-plans.archive', [$property->code, $plan->id]))->assertForbidden();
    $this->post(route('settings.rate-plans.restore', [$property->code, $plan->id]))->assertForbidden();
    $this->get(route('settings.rate-plans.room-types.edit', [$property->code, $plan->id]))->assertForbidden();
    $this->put(route('settings.rate-plans.room-types.update', [$property->code, $plan->id]), ['room_type_ids' => []])->assertForbidden();

    // Another property's record -> 404.
    $this->actingAs($owner)->get(route('settings.rate-plans.edit', [$property->code, $theirs->id]))->assertNotFound();
    $this->put(route('settings.rate-plans.update', [$property->code, $theirs->id]), ['name' => 'Hack'])->assertNotFound();
    $this->post(route('settings.rate-plans.archive', [$property->code, $theirs->id]))->assertNotFound();
    $this->post(route('settings.rate-plans.restore', [$property->code, $theirs->id]))->assertNotFound();
    $this->get(route('settings.rate-plans.room-types.edit', [$property->code, $theirs->id]))->assertNotFound();
    $this->put(route('settings.rate-plans.room-types.update', [$property->code, $theirs->id]), ['room_type_ids' => []])->assertNotFound();

    // Malformed & oversized IDs in URL -> 404.
    $this->get("/p/{$property->code}/settings/rate-plans/abc")->assertNotFound();
    $this->get("/p/{$property->code}/settings/rate-plans/99999999999999999999")->assertNotFound();

    // Arrays in text fields, oversized body IDs, and 1e99999999 amounts -> field errors, never 500.
    $this->post(route('settings.rate-plans.store', $property->code), [
        'name' => ['bad'],
        'pricing_basis' => ['per_room'],
        'room_type_ids' => ['99999999999999999999'],
    ])->assertSessionHasErrors(['name', 'pricing_basis', 'room_type_ids.0']);

    $this->put(route('settings.rate-plans.update', [$property->code, $plan->id]), [
        'name' => ['bad'],
        'description' => ['bad'],
        'extra_adult_amount' => '1e99999999',
        'extra_child_amount' => '1e99999999',
        'group_rate_plan_id' => '99999999999999999999',
    ])->assertSessionHasErrors(['name', 'description', 'extra_adult_amount', 'extra_child_amount', 'group_rate_plan_id']);

    $this->put(route('settings.rate-plans.reorder', $property->code), [
        'order' => ['99999999999999999999'],
    ])->assertSessionHasErrors('order.0');

    expect($theirs->refresh()->name)->toBe('Theirs')
        ->and($plan->refresh()->name)->toBe('Mine');
});
