<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Guests\Guest;
use Tests\Support\PropertyTestHelper;

test('bulk actions change the selection and skip archived guests', function () {
    $property = PropertyTestHelper::createProperty();
    $manager = PropertyTestHelper::addStaff($property);
    [$first, $second] = Guest::factory()->for($property)->count(2)->create()->all();
    $archived = Guest::factory()->for($property)->anonymized()->create();
    $ids = [$first->id, $second->id, $archived->id];

    $this->actingAs($manager)->post(route('guests.bulk.mark-vip', $property->code), ['guest_ids' => $ids])->assertRedirect()->assertInertiaFlash('guestBulkSkipped', [$archived->id]);
    expect($first->refresh()->is_vip)->toBeTrue()
        ->and($second->refresh()->is_vip)->toBeTrue()
        ->and($archived->refresh()->is_vip)->toBeFalse();

    $this->post(route('guests.bulk.blacklist', $property->code), ['guest_ids' => [$first->id]])->assertSessionHasErrors('reason');
    $this->post(route('guests.bulk.blacklist', $property->code), ['guest_ids' => [$first->id], 'reason' => 'Damage'])->assertSessionHasNoErrors();
    expect($first->refresh()->blacklist_reason)->toBe('Damage');

    $this->post(route('guests.bulk.anonymize', $property->code), ['guest_ids' => [$second->id]])->assertSessionHasErrors('confirmation');
    expect($second->refresh()->anonymized_at)->toBeNull();
});

test('bulk actions refuse another property and missing permission', function () {
    $property = PropertyTestHelper::createProperty();
    $mine = Guest::factory()->for($property)->create();
    $foreign = Guest::factory()->for(PropertyTestHelper::createProperty())->create();

    $this->actingAs(PropertyTestHelper::addStaff($property))
        ->post(route('guests.bulk.mark-vip', $property->code), ['guest_ids' => [$mine->id, $foreign->id]])
        ->assertNotFound();
    expect($mine->refresh()->is_vip)->toBeFalse();

    $this->actingAs(PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping))
        ->post(route('guests.bulk.mark-vip', $property->code), ['guest_ids' => [$mine->id]])
        ->assertForbidden();
});
