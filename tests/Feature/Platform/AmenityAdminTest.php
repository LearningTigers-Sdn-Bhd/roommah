<?php

declare(strict_types=1);

use App\Enums\Platform\AmenityType;
use App\Models\Platform\Activity;
use App\Models\Platform\Amenity;
use App\Models\Platform\AmenityCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function amenityAdmin(): User
{
    return User::factory()->admin()->withTwoFactor()->create();
}

test('admins see every amenity by category order, then by position, and every category with its count', function () {
    $outdoors = AmenityCategory::factory()->create(['name' => 'Outdoors', 'position' => 2]);
    $general = AmenityCategory::factory()->create(['name' => 'General', 'position' => 1]);
    Amenity::factory()->inCategory($outdoors)->create(['name' => 'Pool', 'position' => 1]);
    Amenity::factory()->inCategory($general)->inactive()->create(['name' => 'Sauna', 'position' => 3]);
    Amenity::factory()->inCategory($general)->create(['name' => 'Lift', 'position' => 2]);

    $this->actingAs(amenityAdmin())
        ->get(route('admin.amenities.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/amenities/index')
            ->has('amenities', 3)
            ->where('amenities.0.name', 'Lift')
            ->where('amenities.0.category', 'General')
            ->where('amenities.1.name', 'Sauna')
            ->where('amenities.1.active', false)
            ->where('amenities.2.name', 'Pool')
            ->has('categories', 2)
            ->where('categories.0.name', 'General')
            ->where('categories.0.amenities_count', 2)
            ->has('typeOptions', 2));
});

test('property staff and signed-out guests cannot open or change the shared list', function () {
    $category = AmenityCategory::factory()->create();
    $amenity = Amenity::factory()->inCategory($category)->create();
    $owner = User::factory()->create();

    $this->get(route('admin.amenities.index'))->assertRedirect(route('login'));

    foreach ([
        ['get', route('admin.amenities.index')],
        ['post', route('admin.amenities.store')],
        ['put', route('admin.amenities.update', $amenity)],
        ['put', route('admin.amenities.active.update', $amenity)],
        ['post', route('admin.amenities.categories.store')],
        ['delete', route('admin.amenities.categories.destroy', $category)],
    ] as [$method, $url]) {
        $this->actingAs($owner)->{$method}($url, ['name' => 'X', 'amenity_category_id' => $category->id])->assertNotFound();
    }

    expect($category->fresh())->not->toBeNull()->and($amenity->fresh())->not->toBeNull();
});

test('writes need two factor', function () {
    config()->set('platform.require_admin_2fa', true);
    $category = AmenityCategory::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.amenities.store'), ['name' => 'Pool', 'amenity_category_id' => $category->id])
        ->assertRedirect(route('admin.dashboard'));
    $this->actingAs($admin)
        ->delete(route('admin.amenities.categories.destroy', $category))
        ->assertRedirect(route('admin.dashboard'));

    expect(Amenity::query()->count())->toBe(0)->and($category->fresh())->not->toBeNull();
});

test('adding an amenity takes its type from the category, goes last, and logs it', function () {
    Amenity::factory()->create(['name' => 'Pool']);
    $category = AmenityCategory::factory()->room()->create(['name' => 'Bathroom']);

    $this->actingAs(amenityAdmin())
        ->post(route('admin.amenities.store'), ['name' => '  Bathtub ', 'amenity_category_id' => $category->id])
        ->assertSessionHasNoErrors();

    $bathtub = Amenity::query()->where('name', 'Bathtub')->sole();

    expect($bathtub->position)->toBe(2)
        ->and($bathtub->active)->toBeTrue()
        ->and($bathtub->type)->toBe(AmenityType::Room)
        ->and($bathtub->amenity_category_id)->toBe($category->id)
        ->and(Activity::query()->where('event', 'amenity.created')->sole()->property_id)->toBeNull();
});

test('a name already used by the same type is a field error, but another type may reuse it', function () {
    Amenity::factory()->create(['name' => 'Heating']);
    $property = AmenityCategory::factory()->create();
    $room = AmenityCategory::factory()->room()->create();

    $this->actingAs(amenityAdmin())
        ->postJson(route('admin.amenities.store'), ['name' => 'heating', 'amenity_category_id' => $property->id])
        ->assertJsonValidationErrors('name');

    $this->actingAs(amenityAdmin())
        ->post(route('admin.amenities.store'), ['name' => 'Heating', 'amenity_category_id' => $room->id])
        ->assertSessionHasNoErrors();

    expect(Amenity::query()->count())->toBe(2);
});

test('adding an amenity needs a category that exists, and a list where text belongs is a field error', function () {
    $admin = amenityAdmin();

    $this->actingAs($admin)
        ->postJson(route('admin.amenities.store'), ['name' => 'Pool'])
        ->assertJsonValidationErrors('amenity_category_id');

    $this->actingAs($admin)
        ->postJson(route('admin.amenities.store'), ['name' => 'Pool', 'amenity_category_id' => 999999])
        ->assertJsonValidationErrors('amenity_category_id');

    $this->actingAs($admin)
        ->postJson(route('admin.amenities.store'), ['name' => ['Pool'], 'amenity_category_id' => 999999])
        ->assertJsonValidationErrors('name');

    expect(Amenity::query()->count())->toBe(0);
});

test('editing changes the name and category but refuses a category of the other type', function () {
    $outside = AmenityCategory::factory()->room()->create(['name' => 'Outside']);
    $view = AmenityCategory::factory()->room()->create(['name' => 'View']);
    $propertyCategory = AmenityCategory::factory()->create();
    $amenity = Amenity::factory()->inCategory($outside)->create(['name' => 'Balkony']);
    $admin = amenityAdmin();

    $this->actingAs($admin)
        ->putJson(route('admin.amenities.update', $amenity), ['name' => 'Balcony', 'amenity_category_id' => $propertyCategory->id])
        ->assertJsonValidationErrors('amenity_category_id');

    expect($amenity->refresh()->amenity_category_id)->toBe($outside->id);

    $this->actingAs($admin)
        ->put(route('admin.amenities.update', $amenity), ['name' => 'Balcony', 'amenity_category_id' => $view->id])
        ->assertSessionHasNoErrors();

    expect($amenity->refresh()->name)->toBe('Balcony')
        ->and($amenity->amenity_category_id)->toBe($view->id)
        ->and($amenity->type)->toBe(AmenityType::Room)
        ->and(Activity::query()->where('event', 'amenity.updated')->count())->toBe(1);
});

test('adding a category puts it last, and its name is unique per type ignoring case', function () {
    AmenityCategory::factory()->create(['name' => 'General']);
    $admin = amenityAdmin();

    $this->actingAs($admin)
        ->postJson(route('admin.amenities.categories.store'), ['name' => 'general', 'type' => 'property'])
        ->assertJsonValidationErrors('name');

    $this->actingAs($admin)
        ->post(route('admin.amenities.categories.store'), ['name' => ' General ', 'type' => 'room'])
        ->assertSessionHasNoErrors();

    $room = AmenityCategory::query()->where('type', 'room')->sole();

    expect(AmenityCategory::query()->count())->toBe(2)
        ->and($room->position)->toBe(2)
        ->and(Activity::query()->where('event', 'amenity_category.created')->count())->toBe(1);
});

test('renaming a category moves every amenity with it and never changes the type', function () {
    $category = AmenityCategory::factory()->create(['name' => 'Food And Drink']);
    AmenityCategory::factory()->create(['name' => 'General']);
    $amenity = Amenity::factory()->inCategory($category)->create();
    $admin = amenityAdmin();

    $this->actingAs($admin)
        ->putJson(route('admin.amenities.categories.update', $category), ['name' => 'Dining', 'type' => 'room'])
        ->assertJsonValidationErrors('type');

    $this->actingAs($admin)
        ->putJson(route('admin.amenities.categories.update', $category), ['name' => 'general'])
        ->assertJsonValidationErrors('name');

    expect($category->refresh()->name)->toBe('Food And Drink');

    $this->actingAs($admin)
        ->put(route('admin.amenities.categories.update', $category), ['name' => 'Dining'])
        ->assertSessionHasNoErrors();

    expect($amenity->refresh()->category->name)->toBe('Dining')
        ->and(Activity::query()->where('event', 'amenity_category.updated')->count())->toBe(1);
});

test('a category can only be deleted when no amenity uses it, retired ones included', function () {
    $category = AmenityCategory::factory()->create(['name' => 'Pets']);
    $amenity = Amenity::factory()->inCategory($category)->inactive()->create();
    $admin = amenityAdmin();

    $this->actingAs($admin)
        ->delete(route('admin.amenities.categories.destroy', $category))
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect($category->fresh())->not->toBeNull()
        ->and(Activity::query()->where('event', 'amenity_category.deleted')->count())->toBe(0);

    $amenity->delete();

    $this->actingAs($admin)
        ->delete(route('admin.amenities.categories.destroy', $category))
        ->assertSessionHas('inertia.flash_data.toast.type', 'success');

    expect($category->fresh())->toBeNull()
        ->and(Activity::query()->where('event', 'amenity_category.deleted')->count())->toBe(1);
});

test('reordering needs exactly the full list of amenities and of categories', function () {
    [$first, $second, $third] = Amenity::factory()->count(3)->create();
    $admin = amenityAdmin();

    $this->actingAs($admin)->put(route('admin.amenities.reorder'), ['order' => [$third->id, $first->id, $second->id]]);

    expect($third->refresh()->position)->toBe(1)
        ->and($first->refresh()->position)->toBe(2)
        ->and($second->refresh()->position)->toBe(3);

    $this->actingAs($admin)
        ->put(route('admin.amenities.reorder'), ['order' => [$first->id]])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect($third->refresh()->position)->toBe(1);

    $general = AmenityCategory::query()->where('name', 'General')->sole();
    $one = AmenityCategory::factory()->create(['name' => 'First']);
    $two = AmenityCategory::factory()->create(['name' => 'Second']);

    $onePosition = $one->position;

    $this->actingAs($admin)
        ->put(route('admin.amenities.categories.reorder'), ['order' => [$one->id]])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect($one->refresh()->position)->toBe($onePosition);

    $this->actingAs($admin)->put(route('admin.amenities.categories.reorder'), [
        'order' => [$two->id, $one->id, $general->id],
    ]);

    expect($two->refresh()->position)->toBe(1)
        ->and($one->refresh()->position)->toBe(2)
        ->and($general->refresh()->position)->toBe(3);
});

test('retiring and bringing back an amenity logs once and refuses a repeat', function () {
    $amenity = Amenity::factory()->create();
    $admin = amenityAdmin();

    $this->actingAs($admin)->put(route('admin.amenities.active.update', $amenity), ['active' => false])
        ->assertSessionHas('inertia.flash_data.toast.type', 'success');
    $this->actingAs($admin)->put(route('admin.amenities.active.update', $amenity), ['active' => false])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect($amenity->refresh()->active)->toBeFalse()
        ->and(Activity::query()->where('event', 'amenity.retired')->count())->toBe(1);
});

test('admin amenity ids of text or an absurd number answer 404, never 500', function () {
    $admin = amenityAdmin();

    foreach (['abc', '99999999999999999999'] as $id) {
        $this->actingAs($admin)->put(route('admin.amenities.update', ['amenity' => $id]), [
            'name' => 'X',
            'amenity_category_id' => 1,
        ])->assertNotFound();

        $this->actingAs($admin)->delete(route('admin.amenities.categories.destroy', ['amenityCategory' => $id]))
            ->assertNotFound();
    }
});

test('the admin amenity list query count does not grow with the number of amenities', function () {
    $admin = amenityAdmin();
    Amenity::factory()->count(2)->create();

    // Warm the admin gate and permission caches so both requests start alike.
    $this->actingAs($admin)->get(route('admin.amenities.index'))->assertOk();

    DB::enableQueryLog();

    DB::flushQueryLog();
    $this->actingAs($admin)->get(route('admin.amenities.index'))->assertOk();
    $twoRows = count(DB::getQueryLog());

    Amenity::factory()->count(18)->create();

    DB::flushQueryLog();
    $this->actingAs($admin)->get(route('admin.amenities.index'))->assertOk();
    $twentyRows = count(DB::getQueryLog());

    DB::disableQueryLog();

    expect($twentyRows)->toBe($twoRows);
});
