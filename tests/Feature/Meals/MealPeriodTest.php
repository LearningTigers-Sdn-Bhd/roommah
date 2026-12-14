<?php

declare(strict_types=1);

use App\Enums\Meals\MealType;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Meals\MealPeriod;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\MealsTestHelper;
use Tests\Support\PropertyTestHelper;

function periodsUrl(Property $property): string
{
    return "/p/{$property->code}/settings/meal-periods";
}

/**
 * The form payload of the saved periods with changes applied by current name, plus new rows.
 *
 * @param  array<string, array<string, mixed>>  $changes
 * @param  list<array<string, mixed>>  $extra
 * @return array{meal_periods: list<array<string, mixed>>}
 */
function periodsPayload(Property $property, array $changes = [], array $extra = []): array
{
    $rows = MealPeriod::query()->whereBelongsTo($property)->ordered()->get()
        ->map(fn (MealPeriod $period): array => array_merge([
            'id' => $period->id,
            'name' => $period->name,
            'meal_type' => $period->meal_type->value,
            'starts_at' => substr($period->starts_at, 0, 5),
            'ends_at' => substr($period->ends_at, 0, 5),
            'active' => $period->active,
        ], $changes[$period->name] ?? []))
        ->all();

    return ['meal_periods' => [...$rows, ...$extra]];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function newPeriod(array $overrides = []): array
{
    return array_merge(['id' => null, 'name' => 'Hi-tea', 'meal_type' => 'other', 'starts_at' => '15:30', 'ends_at' => '17:00', 'active' => true], $overrides);
}

function periodEvents(): int
{
    return Activity::query()->where('event', 'meal_periods.updated')->count();
}

test('the page lists this property\'s periods by start time', function () {
    ['property' => $property, 'staff' => $staff] = MealsTestHelper::world();
    MealPeriod::factory()->for($property)->inactive()->create(['name' => 'Supper', 'starts_at' => '22:30', 'ends_at' => '23:30']);
    MealPeriod::factory()->create(['name' => 'Other property']);

    $this->actingAs($staff)->get(periodsUrl($property))->assertInertia(fn (Assert $page) => $page
        ->component('settings/meal-periods')
        ->has('mealPeriods', 4)
        ->where('mealPeriods.0.name', 'Breakfast')
        ->where('mealPeriods.0.startsAt', '07:00')
        ->where('mealPeriods.0.mealType', 'breakfast')
        ->where('mealPeriods.3.name', 'Supper')
        ->has('mealTypes', 4));
});

test('a new period lands between lunch and dinner by its start time and is logged once', function () {
    ['property' => $property, 'staff' => $staff] = MealsTestHelper::world();

    $this->actingAs($staff)->put(periodsUrl($property), periodsPayload($property, extra: [newPeriod(['name' => ' Hi-tea '])]))
        ->assertRedirect(periodsUrl($property));

    expect(MealPeriod::query()->whereBelongsTo($property)->ordered()->pluck('name')->all())->toBe(['Breakfast', 'Lunch', 'Hi-tea', 'Dinner'])
        ->and(periodEvents())->toBe(1)
        ->and(Activity::query()->where('event', 'meal_periods.updated')->value('property_id'))->toBe($property->id);
});

test('periods that only touch another period are accepted', function () {
    ['property' => $property, 'staff' => $staff] = MealsTestHelper::world();

    $this->actingAs($staff)->put(periodsUrl($property), periodsPayload($property, extra: [newPeriod(['starts_at' => '14:30', 'ends_at' => '19:00'])]))
        ->assertSessionHasNoErrors();

    expect(MealPeriod::query()->whereBelongsTo($property)->count())->toBe(4);
});

test('the list is validated', function (array $overrides, string $field) {
    ['property' => $property, 'staff' => $staff] = MealsTestHelper::world();

    $this->actingAs($staff)->put(periodsUrl($property), periodsPayload($property, extra: [newPeriod($overrides)]))
        ->assertSessionHasErrors("meal_periods.3.{$field}");

    expect(MealPeriod::query()->whereBelongsTo($property)->count())->toBe(3);
})->with([
    'name is required' => [['name' => ''], 'name'],
    'name is unique ignoring case' => [['name' => 'lUnCh'], 'name'],
    'type is a meal type' => [['meal_type' => 'supper'], 'meal_type'],
    'start is a time' => [['starts_at' => '25:99'], 'starts_at'],
    'end is after start' => [['starts_at' => '17:00', 'ends_at' => '15:30'], 'ends_at'],
    'end differs from start' => [['starts_at' => '17:00', 'ends_at' => '17:00'], 'ends_at'],
]);

test('overlapping an active period is refused and writes nothing', function (array $overrides) {
    ['property' => $property, 'staff' => $staff] = MealsTestHelper::world();

    $this->actingAs($staff)->put(periodsUrl($property), periodsPayload($property, extra: [newPeriod($overrides)]))
        ->assertInertiaFlash('toast.type', 'error');

    expect(MealPeriod::query()->whereBelongsTo($property)->count())->toBe(3)
        ->and(periodEvents())->toBe(0);
})->with([
    'starts inside lunch' => [['starts_at' => '11:00', 'ends_at' => '13:00']],
    'sits inside dinner' => [['starts_at' => '20:00', 'ends_at' => '21:00']],
    'contains breakfast' => [['starts_at' => '06:00', 'ends_at' => '11:00']],
]);

test('an inactive period never blocks an overlap, and reactivating into one is refused', function () {
    ['property' => $property, 'staff' => $staff] = MealsTestHelper::world();

    $this->actingAs($staff)->put(periodsUrl($property), periodsPayload($property, ['Lunch' => ['active' => false]], [newPeriod(['name' => 'Brunch', 'starts_at' => '12:30', 'ends_at' => '13:30'])]))
        ->assertSessionHasNoErrors();

    $this->put(periodsUrl($property), periodsPayload($property, ['Lunch' => ['active' => true]]))
        ->assertInertiaFlash('toast.type', 'error');

    expect(MealsTestHelper::period($property, 'Lunch')->active)->toBeFalse();
});

test('editing keeps the id, swapped names work in one save and a save that changes nothing is not logged', function () {
    ['property' => $property, 'staff' => $staff] = MealsTestHelper::world();
    $lunch = MealsTestHelper::period($property, 'Lunch');

    $this->actingAs($staff)->put(periodsUrl($property), periodsPayload($property))
        ->assertInertiaFlash('toast.type', 'info');
    expect(periodEvents())->toBe(0);

    $this->put(periodsUrl($property), periodsPayload($property, ['Lunch' => ['name' => 'Dinner'], 'Dinner' => ['name' => 'Lunch']]))
        ->assertSessionHasNoErrors();

    expect($lunch->refresh()->name)->toBe('Dinner')
        ->and($lunch->starts_at)->toBe('12:00:00')
        ->and(MealPeriod::query()->whereBelongsTo($property)->ordered()->pluck('name')->all())->toBe(['Breakfast', 'Dinner', 'Lunch'])
        ->and(periodEvents())->toBe(1);
});

test('a list that leaves out a saved period is refused', function () {
    ['property' => $property, 'staff' => $staff] = MealsTestHelper::world();
    $payload = periodsPayload($property);
    array_pop($payload['meal_periods']);

    $this->actingAs($staff)->put(periodsUrl($property), $payload)->assertInertiaFlash('toast.type', 'error');

    expect(MealPeriod::query()->whereBelongsTo($property)->count())->toBe(3)
        ->and(periodEvents())->toBe(0);
});

test('routes need settings permission and a period id of another property is rejected', function () {
    ['property' => $property, 'staff' => $staff] = MealsTestHelper::world();
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $foreign = MealPeriod::factory()->create();

    $this->actingAs($frontDesk)->get(periodsUrl($property))->assertForbidden();
    $this->put(periodsUrl($property), ['meal_periods' => []])->assertForbidden();

    $this->actingAs($staff)->put(periodsUrl($property), ['meal_periods' => [newPeriod(['id' => $foreign->id])]])
        ->assertSessionHasErrors('meal_periods.0.id');
    expect($foreign->refresh()->name)->not->toBe('Hi-tea');
});

test('staff of another property get 404', function () {
    ['property' => $property] = MealsTestHelper::world();
    ['staff' => $outsider] = MealsTestHelper::world();

    $this->actingAs($outsider)->get(periodsUrl($property))->assertNotFound();
});

test('the database enforces the period rules', function (array $attributes) {
    $property = Property::factory()->create();

    DB::table('meal_periods')->insert([
        'property_id' => $property->id, 'name' => 'Tea', 'starts_at' => '15:00', 'ends_at' => '16:00',
        'active' => true, 'created_at' => now(), 'updated_at' => now(), ...$attributes,
    ]);
})->throws(QueryException::class)->with([
    'end after start' => [['starts_at' => '16:00', 'ends_at' => '15:00']],
    'trimmed name' => [['name' => ' Tea ']],
    'non-empty name' => [['name' => '']],
    'known meal type' => [['meal_type' => 'supper']],
]);

test('names are unique per property ignoring case, and the same name in another property is fine', function () {
    $property = Property::factory()->create();
    MealPeriod::factory()->for($property)->create(['name' => 'Tea', 'meal_type' => MealType::Other]);

    expect(MealPeriod::factory()->create(['name' => 'tEa']))->toBeInstanceOf(MealPeriod::class)
        ->and(fn () => MealPeriod::factory()->for($property)->create(['name' => 'tEa']))->toThrow(QueryException::class);
});
