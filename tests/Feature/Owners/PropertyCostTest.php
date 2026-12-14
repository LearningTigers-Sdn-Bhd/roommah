<?php

declare(strict_types=1);

use App\Enums\Owners\CostScope;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Owners\PropertyCost;
use App\Models\Platform\Activity;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\OwnersTestHelper;
use Tests\Support\PropertyTestHelper;

function costsUrl(string $code, string $suffix = ''): string
{
    return '/p/'.$code.'/finance/property-costs'.$suffix;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function costPayload(array $overrides = []): array
{
    return [
        'name' => 'Water bill', 'category' => 'utilities', 'amount' => '100.00', 'recurrence' => 'once',
        'starts_on' => '2026-03', 'scope' => 'all_units', 'allocation' => 'equally', ...$overrides,
    ];
}

test('staff add a one-off cost and the dates land on month boundaries', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();

    $this->actingAs($staff)->post(costsUrl($property->code), costPayload())->assertRedirect();

    $cost = PropertyCost::query()->sole();
    expect($cost->starts_on->toDateString())->toBe('2026-03-01')->and($cost->ends_on)->toBeNull()
        ->and($cost->amount)->toBe('100.00')->and($cost->created_by)->toBe($staff->id);
    expect(Activity::query()->where('event', 'property-cost.created')->count())->toBe(1);
});

test('a monthly cost stores the last day of its last month', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();

    $this->actingAs($staff)->post(costsUrl($property->code), costPayload(['recurrence' => 'monthly', 'starts_on' => '2026-01', 'ends_on' => '2026-02']))->assertRedirect();

    expect(PropertyCost::query()->sole()->ends_on->toDateString())->toBe('2026-02-28');
});

test('a chosen-units cost keeps its rooms, and the list shows them', function () {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();

    $this->actingAs($staff)->post(costsUrl($property->code), costPayload(['scope' => 'chosen_units', 'room_ids' => [$rooms[1]->id, $rooms[0]->id]]))->assertRedirect();

    $this->actingAs($staff)->get(costsUrl($property->code))->assertInertia(fn (Assert $page) => $page
        ->component('finance/property-costs/index')
        ->where('costs.0.roomNumbers', ['A-1', 'A-2'])
        ->where('canManage', true)
        ->has('rooms', 3));
});

test('invalid amounts, dates and rooms are field errors and save nothing', function (array $override, string $field) {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();
    $foreign = OwnersTestHelper::world(1)['rooms'][0];
    $override = array_map(fn ($value) => $value === '#foreign' ? [$foreign->id] : ($value === '#dup' ? [$rooms[0]->id, $rooms[0]->id] : $value), $override);

    $this->actingAs($staff)->post(costsUrl($property->code), costPayload($override))->assertSessionHasErrors($field);

    expect(PropertyCost::query()->count())->toBe(0);
})->with([
    'zero' => [['amount' => '0.00'], 'amount'],
    'negative' => [['amount' => '-5'], 'amount'],
    'three decimals' => [['amount' => '1.005'], 'amount'],
    'exponent' => [['amount' => '1e99999999'], 'amount'],
    'list as amount' => [['amount' => ['1']], 'amount'],
    'too large' => [['amount' => '12345678901.00'], 'amount'],
    'bad month' => [['starts_on' => '2026-13'], 'starts_on'],
    'full date' => [['starts_on' => '2026-03-01'], 'starts_on'],
    'old year' => [['starts_on' => '1999-03'], 'starts_on'],
    'end on a one-off' => [['ends_on' => '2026-05'], 'ends_on'],
    'end before start' => [['recurrence' => 'monthly', 'ends_on' => '2026-01'], 'ends_on'],
    'unknown category' => [['category' => 'gold'], 'category'],
    'chosen with no rooms' => [['scope' => 'chosen_units'], 'room_ids'],
    'rooms on all units' => [['room_ids' => [1]], 'room_ids'],
    'room of another property' => [['scope' => 'chosen_units', 'room_ids' => '#foreign'], 'room_ids.0'],
    'duplicate room' => [['scope' => 'chosen_units', 'room_ids' => '#dup'], 'room_ids.1'],
    'blank name' => [['name' => '   '], 'name'],
]);

test('an archived or bed room is refused as a chosen unit', function () {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();
    $rooms[0]->forceFill(['archived_at' => now()])->save();

    $this->actingAs($staff)->post(costsUrl($property->code), costPayload(['scope' => 'chosen_units', 'room_ids' => [$rooms[0]->id]]));

    expect(PropertyCost::query()->count())->toBe(0);
});

test('staff edit a cost, and an unchanged save logs nothing', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $this->actingAs($staff)->post(costsUrl($property->code), costPayload());
    $cost = PropertyCost::query()->sole();

    $this->actingAs($staff)->put(costsUrl($property->code, '/'.$cost->id), costPayload(['amount' => '120.50']))->assertRedirect();
    expect($cost->refresh()->amount)->toBe('120.50');

    $before = Activity::query()->count();
    $this->actingAs($staff)->put(costsUrl($property->code, '/'.$cost->id), costPayload(['amount' => '120.50']))->assertRedirect();
    expect(Activity::query()->count())->toBe($before);
});

test('changing only the chosen rooms counts as a change', function () {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();
    $this->actingAs($staff)->post(costsUrl($property->code), costPayload(['scope' => 'chosen_units', 'room_ids' => [$rooms[0]->id]]));
    $cost = PropertyCost::query()->sole();

    $this->actingAs($staff)->put(costsUrl($property->code, '/'.$cost->id), costPayload(['scope' => 'chosen_units', 'room_ids' => [$rooms[1]->id]]));

    expect($cost->rooms()->pluck('rooms.id')->all())->toBe([$rooms[1]->id]);
});

test('switching a cost to all units clears its rooms', function () {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();
    $this->actingAs($staff)->post(costsUrl($property->code), costPayload(['scope' => 'chosen_units', 'room_ids' => [$rooms[0]->id]]));
    $cost = PropertyCost::query()->sole();

    $this->actingAs($staff)->put(costsUrl($property->code, '/'.$cost->id), costPayload())->assertRedirect();

    expect(DB::table('property_cost_rooms')->count())->toBe(0);
});

test('stopping a monthly cost ends it after the chosen month and that month is still charged', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $cost = PropertyCost::factory()->for($property)->monthly('2026-01-01')->create();
    $url = costsUrl($property->code, '/'.$cost->id.'/stop');

    $this->actingAs($staff)->post($url, ['month' => '2026-06'])->assertRedirect();
    expect($cost->refresh()->ends_on->toDateString())->toBe('2026-06-30');

    $this->actingAs($staff)->post($url, ['month' => '2025-12']);
    expect($cost->refresh()->ends_on->toDateString())->toBe('2026-06-30');
});

test('a one-off cost cannot be stopped and an archived cost cannot be edited or stopped', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $once = PropertyCost::factory()->for($property)->create();
    $archived = PropertyCost::factory()->for($property)->monthly()->archived()->create(['amount' => '10.00']);

    $this->actingAs($staff)->post(costsUrl($property->code, '/'.$once->id.'/stop'), ['month' => '2026-06']);
    $this->actingAs($staff)->post(costsUrl($property->code, '/'.$archived->id.'/stop'), ['month' => '2026-06']);
    $this->actingAs($staff)->put(costsUrl($property->code, '/'.$archived->id), costPayload(['amount' => '99.00']));

    expect($once->refresh()->ends_on)->toBeNull()->and($archived->refresh()->ends_on)->toBeNull()->and($archived->amount)->toBe('10.00');
});

test('archiving keeps the row and a second archive is refused', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $cost = PropertyCost::factory()->for($property)->create();

    $this->actingAs($staff)->delete(costsUrl($property->code, '/'.$cost->id))->assertRedirect();
    $stamp = $cost->refresh()->archived_at;
    $this->actingAs($staff)->delete(costsUrl($property->code, '/'.$cost->id))->assertRedirect();

    expect($stamp)->not->toBeNull()->and($cost->refresh()->archived_at->equalTo($stamp))->toBeTrue()
        ->and(Activity::query()->where('event', 'property-cost.archived')->count())->toBe(1);
});

test('the month filter lists the costs that apply and hides archived ones, a bad month answers 404', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    PropertyCost::factory()->for($property)->create(['name' => 'March only']);
    PropertyCost::factory()->for($property)->monthly('2026-05-01')->create(['name' => 'From May']);
    PropertyCost::factory()->for($property)->archived()->create(['name' => 'Gone']);

    $names = fn (string $month) => collect($this->actingAs($staff)->get(costsUrl($property->code).'?month='.$month)->viewData('page')['props']['costs'])->pluck('name')->all();

    expect($names('2026-03'))->toBe(['March only'])->and($names('2026-06'))->toBe(['From May']);

    foreach (['abc', '2026-13', '2026-3', '99999999999999999999', '2026-03-01'] as $bad) {
        $this->actingAs($staff)->get(costsUrl($property->code).'?month='.$bad)->assertNotFound();
    }
    $this->actingAs($staff)->get(costsUrl($property->code).'?month[]=1')->assertNotFound();
});

test('view permission reads, manage permission writes, anyone else gets 403', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $cost = PropertyCost::factory()->for($property)->create();
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);

    $this->actingAs($frontDesk)->get(costsUrl($property->code))->assertForbidden();
    $this->actingAs($frontDesk)->post(costsUrl($property->code), costPayload())->assertForbidden();
    $this->actingAs($frontDesk)->put(costsUrl($property->code, '/'.$cost->id), costPayload())->assertForbidden();
    $this->actingAs($frontDesk)->delete(costsUrl($property->code, '/'.$cost->id))->assertForbidden();
    $this->actingAs($staff)->get(costsUrl($property->code))->assertOk();
});

test('a cost of another property and malformed ids answer 404, the feature off answers 404', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $foreign = PropertyCost::factory()->for(OwnersTestHelper::world()['property'])->create();

    $this->actingAs($staff)->put(costsUrl($property->code, '/'.$foreign->id), costPayload())->assertNotFound();
    $this->actingAs($staff)->delete(costsUrl($property->code, '/'.$foreign->id))->assertNotFound();
    $this->actingAs($staff)->post(costsUrl($property->code, '/'.$foreign->id.'/stop'), ['month' => '2026-06'])->assertNotFound();

    foreach (['abc', '99999999999999999999', '-1', '1e9'] as $id) {
        $this->actingAs($staff)->put(costsUrl($property->code, '/'.$id), costPayload())->assertNotFound();
    }

    $off = OwnersTestHelper::world(featureOn: false);
    $this->actingAs($off['staff'])->get(costsUrl($off['property']->code))->assertNotFound();
    expect($foreign->refresh()->archived_at)->toBeNull();
});

test('the database refuses a cost that is not on month boundaries', function () {
    ['property' => $property] = OwnersTestHelper::world();

    expect(fn () => PropertyCost::factory()->for($property)->create(['starts_on' => '2026-03-15']))->toThrow(QueryException::class)
        ->and(fn () => PropertyCost::factory()->for($property)->monthly('2026-03-01', '2026-05-30')->create())->toThrow(QueryException::class);
});

test('the cost list runs the same queries however many costs exist', function () {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world(3);
    $first = PropertyCost::factory()->for($property)->create(['scope' => CostScope::ChosenUnits]);
    $first->rooms()->attach($rooms[0]->id, ['property_id' => $property->id]);
    $this->actingAs($staff)->get(costsUrl($property->code));

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($staff)->get(costsUrl($property->code));
    $small = count(DB::getQueryLog());

    foreach (range(1, 4) as $index) {
        $cost = PropertyCost::factory()->for($property)->create(['scope' => CostScope::ChosenUnits]);
        $cost->rooms()->attach($rooms[$index % 3]->id, ['property_id' => $property->id]);
    }

    DB::flushQueryLog();
    $this->actingAs($staff)->get(costsUrl($property->code));

    expect(count(DB::getQueryLog()))->toBe($small);
});
