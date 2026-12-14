<?php

declare(strict_types=1);

use App\Features\Meals;
use App\Models\Meals\MealPeriod;
use App\Models\User;
use Laravel\Pennant\Feature;
use Tests\Support\MealsTestHelper;

test('with the flag off every Meals route answers 404 and no period exists', function () {
    ['property' => $property, 'staff' => $staff] = MealsTestHelper::world(featureOn: false);
    $code = $property->code;

    $this->actingAs($staff)->get("/p/{$code}/settings/meal-periods")->assertNotFound();
    $this->put("/p/{$code}/settings/meal-periods", ['meal_periods' => []])->assertNotFound();
    $this->get("/p/{$code}/reports/meal-counts")->assertNotFound();

    expect(MealPeriod::query()->whereBelongsTo($property)->count())->toBe(0);
});

test('a platform admin turns Meals on for one property only and seeds its periods once', function () {
    ['property' => $property] = MealsTestHelper::world(featureOn: false);
    $other = MealsTestHelper::world(featureOn: false)['property'];
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $url = "/admin/properties/{$property->code}/meals/feature";

    $this->actingAs($admin)->post($url, ['active' => true]);
    MealPeriod::query()->whereBelongsTo($property)->where('name', 'Lunch')->update(['name' => 'Midday meal']);
    $this->post($url, ['active' => true]);

    expect(Feature::for($property)->active(Meals::class))->toBeTrue()
        ->and(Feature::for($other)->active(Meals::class))->toBeFalse()
        ->and(MealPeriod::query()->whereBelongsTo($property)->ordered()->pluck('name')->all())->toBe(['Breakfast', 'Midday meal', 'Dinner'])
        ->and(MealPeriod::query()->whereBelongsTo($other)->count())->toBe(0);

    $this->post($url, ['active' => false]);

    expect(Feature::for($property)->active(Meals::class))->toBeFalse()
        ->and(MealPeriod::query()->whereBelongsTo($property)->count())->toBe(3);
});

test('staff cannot switch the flag themselves', function () {
    ['property' => $property, 'staff' => $staff] = MealsTestHelper::world(featureOn: false);

    $this->actingAs($staff)->post("/admin/properties/{$property->code}/meals/feature", ['active' => true])->assertNotFound();

    expect(Feature::for($property)->active(Meals::class))->toBeFalse();
});
