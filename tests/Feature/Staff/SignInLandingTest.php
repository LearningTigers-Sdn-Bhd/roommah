<?php

declare(strict_types=1);

use App\Models\Property\Property;
use App\Models\Property\PropertyGroup;
use App\Models\User;
use Tests\Support\OwnersTestHelper;

/** @return array{User, Property, Property} */
function staffOfTwo(): array
{
    $first = OwnersTestHelper::world(1);
    $second = OwnersTestHelper::world(1);
    $first['property']->update(['name' => 'Alpha']);
    $second['property']->update(['name' => 'Beta']);
    $user = $first['staff'];
    // Join the second property the same way the first was joined.
    $second['property']->memberships()->create(['user_id' => $user->id]);

    return [$user, $first['property'], $second['property']];
}

test('sign-in opens the first property by name, then the last one opened', function () {
    [$user, $alpha, $beta] = staffOfTwo();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('property.dashboard', $alpha));
    $this->get(route('property.dashboard', $beta), ['Accept' => 'text/html']);

    expect($user->fresh()->last_property_id)->toBe($beta->id);
    $this->get(route('dashboard'))->assertRedirect(route('property.dashboard', $beta));
});

test('a prefetch does not change the remembered property', function () {
    [$user, , $beta] = staffOfTwo();

    $this->actingAs($user)->get(route('property.dashboard', $beta), ['Accept' => 'text/html', 'Purpose' => 'prefetch']);

    expect($user->fresh()->last_property_id)->toBeNull();
});

test('sign-in opens the last group while two of its properties are open to the user', function () {
    [$user, $alpha, $beta] = staffOfTwo();
    $group = PropertyGroup::factory()->create();
    Property::query()->whereKey([$alpha->id, $beta->id])->update(['property_group_id' => $group->id]);

    $this->actingAs($user)->get(route('group.dashboard', $group), ['Accept' => 'text/html'])->assertOk();
    $this->get(route('dashboard'))->assertRedirect(route('group.dashboard', $group));

    $beta->memberships()->where('user_id', $user->id)->delete();
    $this->get(route('dashboard'))->assertRedirect(route('property.dashboard', $alpha));
});
