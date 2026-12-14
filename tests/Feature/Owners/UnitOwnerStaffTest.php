<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Owners\UnitOwner;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Notifications\Owners\UnitOwnerInvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\OwnersTestHelper;
use Tests\Support\PropertyTestHelper;

function ownersUrl(string $code, string $suffix = ''): string
{
    return '/p/'.$code.'/settings/unit-owners'.$suffix;
}

test('staff create, edit and archive an owner', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();

    $this->actingAs($staff)->post(ownersUrl($property->code), OwnersTestHelper::individual())->assertRedirect();

    $owner = UnitOwner::query()->where('property_id', $property->id)->sole();
    expect($owner->name)->toBe('Aisha Rahman')->and($owner->kind->value)->toBe('individual');

    $this->actingAs($staff)->put(ownersUrl($property->code, '/'.$owner->id), OwnersTestHelper::individual('Aisha R.'))->assertRedirect();
    expect($owner->refresh()->name)->toBe('Aisha R.');

    $this->actingAs($staff)->delete(ownersUrl($property->code, '/'.$owner->id))->assertRedirect();
    expect($owner->refresh()->archived_at)->not->toBeNull();

    $events = Activity::query()->where('property_id', $property->id)->pluck('event')->all();
    expect($events)->toContain('unit-owner.created', 'unit-owner.updated', 'unit-owner.archived');
});

test('the list shows owners, ownerships and masked bank details only', function () {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);
    OwnersTestHelper::contract($property, $owner, $rooms[0]);

    $this->actingAs($staff)->put(ownersUrl($property->code, '/'.$owner->id.'/bank'), [
        'bank_name' => 'Maybank', 'account_name' => 'Aisha Rahman', 'account_number' => '5123456789012',
    ])->assertRedirect();

    $response = $this->actingAs($staff)->get(ownersUrl($property->code));
    $response->assertInertia(fn (Assert $page) => $page
        ->component('settings/unit-owners/index')
        ->has('owners', 1)
        ->where('owners.0.units.0.roomNumber', 'A-1')
        ->where('owners.0.bank.accountNumberMasked', '••••9012'));
    expect($response->getContent())->not->toContain('5123456789012');
});

test('a user without settings.manage gets 403, another property answers 404, feature off answers 404', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $other = OwnersTestHelper::world();
    $housekeeper = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);

    $this->actingAs($housekeeper)->get(ownersUrl($property->code))->assertForbidden();
    $this->actingAs($staff)->get(ownersUrl($other['property']->code))->assertNotFound();

    $off = OwnersTestHelper::world(featureOn: false);
    $this->actingAs($off['staff'])->get(ownersUrl($off['property']->code))->assertNotFound();
});

test('an owner of another property answers 404 on every write', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $foreign = OwnersTestHelper::owner(OwnersTestHelper::world()['property']);

    $this->actingAs($staff)->put(ownersUrl($property->code, '/'.$foreign->id), OwnersTestHelper::individual())->assertNotFound();
    $this->actingAs($staff)->delete(ownersUrl($property->code, '/'.$foreign->id))->assertNotFound();
    $this->actingAs($staff)->put(ownersUrl($property->code, '/'.$foreign->id.'/bank'), [])->assertNotFound();
    $this->actingAs($staff)->post(ownersUrl($property->code, '/'.$foreign->id.'/login/resend'))->assertNotFound();
});

test('malformed and oversized ids answer 404 instead of an error', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();

    foreach (['abc', '99999999999999999999', '1e99', '-1'] as $id) {
        $this->actingAs($staff)->put(ownersUrl($property->code, '/'.$id), OwnersTestHelper::individual())->assertNotFound();
        $this->actingAs($staff)->post(ownersUrl($property->code, '/'.$id.'/units/'.$id.'/end'), ['ends_on' => '2026-01-01'])->assertNotFound();
    }
});

test('malformed input is a field error, never a server error', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();

    $this->actingAs($staff)->post(ownersUrl($property->code), ['kind' => ['x'], 'name' => ['a'], 'email' => 'nope'])->assertSessionHasErrors(['kind', 'name', 'email']);
    $this->actingAs($staff)->post(ownersUrl($property->code), [...OwnersTestHelper::individual(), 'kind' => 'company'])->assertSessionHasErrors(['registration_number', 'pic_name']);
    expect(UnitOwner::query()->count())->toBe(0);
});

test('a company owner keeps the person in charge and clears individual-only columns', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();

    $this->actingAs($staff)->post(ownersUrl($property->code), [
        'kind' => 'company', 'name' => 'Sunrise Sdn Bhd', 'email' => 'office@sunrise.test', 'address' => '1 Jalan Satu',
        'registration_number' => '201901000001', 'pic_name' => 'Lim', 'pic_identity_number' => '800101-10-1234',
        'pic_gender' => 'male', 'pic_phone' => '+60111222333', 'pic_email' => 'lim@sunrise.test',
    ])->assertRedirect();

    $owner = UnitOwner::query()->sole();
    expect($owner->registration_number)->toBe('201901000001')->and($owner->identity_number)->toBeNull();
    expect(DB::table('unit_owners')->value('pic_identity_number'))->not->toBe('800101-10-1234');
});

test('two active owners cannot share a name, an archived name is free again', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();

    $this->actingAs($staff)->post(ownersUrl($property->code), OwnersTestHelper::individual('Aisha Rahman'))->assertRedirect();
    $this->actingAs($staff)->post(ownersUrl($property->code), OwnersTestHelper::individual('aisha rahman'))->assertRedirect();

    expect(UnitOwner::query()->count())->toBe(1);

    UnitOwner::query()->update(['archived_at' => now()]);
    $this->actingAs($staff)->post(ownersUrl($property->code), OwnersTestHelper::individual('Aisha Rahman'))->assertRedirect();
    expect(UnitOwner::query()->count())->toBe(2);
});

test('archive is refused while the owner still holds a unit and allowed once it ended', function () {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);
    $contract = OwnersTestHelper::contract($property, $owner, $rooms[0]);

    $this->actingAs($staff)->delete(ownersUrl($property->code, '/'.$owner->id))->assertRedirect();
    expect($owner->refresh()->archived_at)->toBeNull();

    $contract->update(['ends_on' => '2026-10-13']);
    $this->actingAs($staff)->delete(ownersUrl($property->code, '/'.$owner->id))->assertRedirect();
    expect($owner->refresh()->archived_at)->not->toBeNull();
    expect($owner->contracts()->count())->toBe(1);
});

test('a new login email sends a single-use link and stores only its hash, no password', function () {
    Notification::fake();
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();

    $this->actingAs($staff)->post(ownersUrl($property->code), OwnersTestHelper::individual(loginEmail: 'Aisha.Login@Example.test'))->assertRedirect();

    $link = UnitOwner::query()->sole()->openLink;
    expect($link->email)->toBe('aisha.login@example.test')
        ->and($link->user_id)->toBeNull()
        ->and($link->token_hash)->toHaveLength(64)
        ->and($link->expires_at->diffInHours(now(), true))->toBeBetween(71, 72)
        ->and(User::query()->where('email', 'aisha.login@example.test')->exists())->toBeFalse();

    Notification::assertSentOnDemand(UnitOwnerInvitationNotification::class);
    $logged = json_encode(Activity::query()->pluck('properties'));
    expect($logged)->not->toContain($link->token_hash);
});

test('login email of staff or admin accounts is refused and rolls the owner back', function () {
    Notification::fake();
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();

    $this->actingAs($staff)->post(ownersUrl($property->code), OwnersTestHelper::individual(loginEmail: $staff->email))->assertRedirect();

    expect(UnitOwner::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('an existing owner login gets a pending link without a token', function () {
    Notification::fake();
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $login = User::factory()->unitOwner()->create(['email' => 'known@example.test']);

    $this->actingAs($staff)->post(ownersUrl($property->code), OwnersTestHelper::individual(loginEmail: 'known@example.test'))->assertRedirect();

    $link = UnitOwner::query()->sole()->openLink;
    expect($link->user_id)->toBe($login->id)->and($link->status->value)->toBe('pending')->and($link->token_hash)->toBeNull();
});

test('a deactivated owner login is refused', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    User::factory()->unitOwner()->deactivated()->create(['email' => 'gone@example.test']);

    $this->actingAs($staff)->post(ownersUrl($property->code), OwnersTestHelper::individual(loginEmail: 'gone@example.test'));

    expect(UnitOwner::query()->count())->toBe(0);
});

test('resend issues a fresh token, and a second resend inside five minutes is refused', function () {
    Notification::fake();
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $this->actingAs($staff)->post(ownersUrl($property->code), OwnersTestHelper::individual(loginEmail: 'a@example.test'));
    $owner = UnitOwner::query()->sole();
    $first = $owner->openLink->token_hash;

    $this->actingAs($staff)->post(ownersUrl($property->code, '/'.$owner->id.'/login/resend'))->assertRedirect();
    expect($owner->openLink()->first()->token_hash)->toBe($first);

    $this->travel(6)->minutes();
    $this->actingAs($staff)->post(ownersUrl($property->code, '/'.$owner->id.'/login/resend'))->assertRedirect();
    expect($owner->openLink()->first()->token_hash)->not->toBe($first);
});

test('removing the login email revokes the link', function () {
    Notification::fake();
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $this->actingAs($staff)->post(ownersUrl($property->code), OwnersTestHelper::individual(loginEmail: 'a@example.test'));
    $owner = UnitOwner::query()->sole();

    $this->actingAs($staff)->put(ownersUrl($property->code, '/'.$owner->id), OwnersTestHelper::individual(loginEmail: null))->assertRedirect();

    expect($owner->openLink()->first())->toBeNull()->and($owner->links()->sole()->status->value)->toBe('revoked');
});

test('saving unchanged details logs nothing', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $this->actingAs($staff)->post(ownersUrl($property->code), OwnersTestHelper::individual());
    $owner = UnitOwner::query()->sole();
    $before = Activity::query()->count();

    $this->actingAs($staff)->put(ownersUrl($property->code, '/'.$owner->id), OwnersTestHelper::individual())->assertRedirect();

    expect(Activity::query()->count())->toBe($before);
});

test('the owner list runs the same queries however many owners exist', function () {
    // Two spare rooms stay free, so the room picker loads its types in both runs.
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world(5);
    $first = OwnersTestHelper::owner($property, 'One');
    OwnersTestHelper::contract($property, $first, $rooms[0]);
    $this->actingAs($staff)->get(ownersUrl($property->code));

    DB::enableQueryLog();
    $this->actingAs($staff)->get(ownersUrl($property->code));
    $small = count(DB::getQueryLog());
    DB::disableQueryLog();

    foreach (['Two', 'Three'] as $index => $name) {
        $owner = OwnersTestHelper::owner($property, $name);
        OwnersTestHelper::contract($property, $owner, $rooms[$index + 1]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($staff)->get(ownersUrl($property->code));
    $large = count(DB::getQueryLog());

    expect($large)->toBe($small);
});
