<?php

declare(strict_types=1);

use App\Actions\Guests\CreateGuest;
use App\Actions\Guests\UpdateGuest;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestNote;
use App\Models\Guests\Tag;
use App\Models\Platform\Activity;
use App\Services\Guests\GuestName;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

function guestPayload(array $overrides = []): array
{
    return [
        'full_name' => 'Aisyah binti Rahman',
        'email' => 'aisyah@example.com',
        'phone' => '012-345 6789',
        'nationality_code' => 'MY',
        'country_code' => 'MY',
        'tags' => [],
        ...$overrides,
    ];
}

test('names are normalized to a comparable key while preserving display name', function (string $name, string $key) {
    expect(app(GuestName::class)->key($name))->toBe($key);
})->with([
    'case and spaces' => ['  AISYAH   Rahman ', 'aisyah rahman'],
    'word order' => ['Rahman, Aisyah', 'aisyah rahman'],
    'binti' => ['Aisyah binti Rahman', 'aisyah rahman'],
    'bin' => ['Ahmad bin Ali', 'ahmad ali'],
    'b. abbreviation' => ['Ahmad b. Ali', 'ahmad ali'],
    'bte' => ['Nor bte Ismail', 'ismail nor'],
    'bt.' => ['Siti Aminah bt. Hassan', 'aminah hassan siti'],
    'a/l' => ['Kumar a/l Raju', 'kumar raju'],
    'a/p' => ['Devi a/p Subramaniam', 'devi subramaniam'],
    'accents' => ['José Müller', 'jose muller'],
    'bin inside a word is kept' => ['Robin Binu', 'binu robin'],
    'nothing left falls back to lowercase name' => ['bin', 'bin'],
]);

test('creating and updating a guest preserves display name and updates name key', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    $guest = app(CreateGuest::class)($owner, $property, ['full_name' => 'Aisyah binti Rahman']);
    expect($guest->refresh()->full_name)->toBe('Aisyah binti Rahman')
        ->and($guest->name_key)->toBe('aisyah rahman');

    app(UpdateGuest::class)($owner, $guest, ['full_name' => 'Siti Nur']);
    expect($guest->refresh()->full_name)->toBe('Siti Nur')
        ->and($guest->name_key)->toBe('nur siti');
});

test('a guest is added with local phone normalized to E.164 and shared family contacts allowed', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    $this->actingAs($owner)
        ->post(route('guests.store', $property->code), guestPayload(['tags' => ['Corporate']]))
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Aisyah binti Rahman added.']);

    $first = Guest::query()->sole();

    expect($first->property_id)->toBe($property->id)
        ->and($first->phone)->toBe('+60123456789')
        ->and($first->name_key)->toBe('aisyah rahman')
        ->and($first->tags->pluck('name')->all())->toBe(['Corporate']);

    $createdLog = Activity::query()->where('event', 'guest.created')->sole();
    expect($createdLog->property_id)->toBe($property->id)
        ->and($createdLog->properties->toJson())->not->toContain('Aisyah')
        ->and($createdLog->properties->toJson())->not->toContain('aisyah@example.com');

    // Family member sharing the same email and phone is accepted.
    $this->post(route('guests.store', $property->code), guestPayload(['full_name' => 'Farah binti Rahman']))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Guest::query()->where('property_id', $property->id)->count())->toBe(2);
});

test('a guest can be added with only a name and uses property country for local phone numbers', function () {
    $property = PropertyTestHelper::createProperty();
    $property->forceFill(['country_code' => 'SG'])->save();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    $response = $this->actingAs($owner)->post(route('guests.store', $property->code), [
        'full_name' => 'Sara Lim',
        'phone' => '9123 4567',
    ]);

    $guest = Guest::query()->sole();

    $response->assertRedirect(route('guests.show', [$property->code, $guest]));
    expect($guest->phone)->toBe('+6591234567')
        ->and($guest->email)->toBeNull()
        ->and($guest->tags)->toBeEmpty();
});

test('an international phone with country code is accepted and invalid input is rejected', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $url = route('guests.store', $property->code);

    $this->actingAs($owner)
        ->post($url, guestPayload(['phone' => '+65 6123 4567']))
        ->assertSessionHasNoErrors();

    expect(Guest::query()->sole()->phone)->toBe('+6561234567');

    $this->post($url, guestPayload(['phone' => '12345']))->assertSessionHasErrors('phone');
    $this->post($url, guestPayload(['full_name' => '']))->assertSessionHasErrors('full_name');
    $this->post($url, guestPayload(['nationality_code' => 'ZZ']))->assertSessionHasErrors('nationality_code');
    $this->post($url, ['full_name' => ['not-a-string'], 'phone' => ['0123456789']])
        ->assertSessionHasErrors(['full_name', 'phone']);

    expect(Guest::query()->count())->toBe(1);
});

test('updating a guest saves profile, replaces tags and logs changed field names without personal values', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $guest = Guest::factory()->for($property)->create(['full_name' => 'Old Name', 'email' => 'old@example.com']);
    $guest->tags()->attach(Tag::factory()->for($property)->create(['name' => 'Old tag']));

    $this->actingAs($owner)
        ->put(route('guests.update', [$property->code, $guest]), guestPayload([
            'full_name' => 'New Name',
            'email' => 'new-secret@example.com',
            'tags' => ['Regular'],
        ]))
        ->assertRedirect(route('guests.show', [$property->code, $guest]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'New Name saved.']);

    $log = Activity::query()->where('event', 'guest.updated')->sole();

    expect($guest->refresh()->full_name)->toBe('New Name')
        ->and($guest->tags()->pluck('name')->all())->toBe(['Regular'])
        ->and($log->property_id)->toBe($property->id)
        ->and($log->properties['changed'])->toContain('full_name', 'email')
        ->and($log->properties->toJson())->not->toContain('New Name')
        ->and($log->properties->toJson())->not->toContain('new-secret@example.com');
});

test('detail page sends edit form options only to staff with guests.manage for non-anonymized guests', function () {
    $property = PropertyTestHelper::createProperty();
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $finance = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Finance);
    $guest = Guest::factory()->for($property)->create();
    $anonymized = Guest::factory()->for($property)->anonymized()->create();

    $this->actingAs($frontDesk)
        ->get(route('guests.show', [$property->code, $guest]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('formOptions.countries')
            ->has('formOptions.genders')
            ->has('formOptions.locales')
            ->has('formOptions.tags'));

    $this->get(route('guests.show', [$property->code, $anonymized]))
        ->assertInertia(fn (Assert $page) => $page->where('formOptions', null));

    $this->actingAs($finance)
        ->get(route('guests.show', [$property->code, $guest]))
        ->assertInertia(fn (Assert $page) => $page->where('formOptions', null));
});

test('a merged or anonymized guest cannot be edited', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $survivor = Guest::factory()->for($property)->create();
    $merged = Guest::factory()->for($property)->create(['merged_into_id' => $survivor->id]);
    $anonymized = Guest::factory()->for($property)->anonymized()->create(['full_name' => 'Archived User #1']);

    $this->actingAs($owner)
        ->put(route('guests.update', [$property->code, $anonymized]), guestPayload())
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Archived User #1 cannot be edited.']);

    $this->put(route('guests.update', [$property->code, $merged]), guestPayload())->assertNotFound();

    expect(app(UpdateGuest::class)($owner, $merged, ['full_name' => 'Changed']))->toBeFalse()
        ->and($anonymized->refresh()->full_name)->toBe('Archived User #1')
        ->and($merged->refresh()->full_name)->not->toBe('Changed')
        ->and(Activity::query()->where('event', 'guest.updated')->count())->toBe(0);
});

test('tags are reused case-insensitively within a property and never shared across properties', function () {
    $property = PropertyTestHelper::createProperty();
    $otherProperty = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    $foreignTag = Tag::factory()->for($otherProperty)->create(['name' => 'Corporate']);
    $existingTag = Tag::factory()->for($property)->create(['name' => 'Corporate']);

    $this->actingAs($owner)->post(
        route('guests.store', $property->code),
        guestPayload(['tags' => ['corporate', ' CORPORATE ', 'Family']]),
    );

    $guest = Guest::query()->sole();

    expect($guest->tags->pluck('id')->all())->toContain($existingTag->id)->not->toContain($foreignTag->id)
        ->and($guest->tags)->toHaveCount(2)
        ->and(Tag::query()->where('property_id', $property->id)->count())->toBe(2);
});

test('a tag inserted after the lookup is reused inside the profile transaction', function () {
    $property = PropertyTestHelper::createProperty();
    $inserted = false;
    DB::listen(function (QueryExecuted $query) use ($property, &$inserted): void {
        if (! $inserted && str_contains($query->sql, 'from "tags"') && in_array('corporate', $query->bindings, true)) {
            $inserted = true;
            Tag::factory()->for($property)->create(['name' => 'Corporate']);
        }
    });

    $guest = app(CreateGuest::class)(null, $property, ['full_name' => 'Test Guest'], ['corporate']);
    expect($inserted)->toBeTrue()->and($guest->tags()->pluck('name')->all())->toBe(['Corporate']);
});

test('database rejects duplicate tag names within a property ignoring case', function () {
    $property = PropertyTestHelper::createProperty();
    $otherProperty = PropertyTestHelper::createProperty();

    Tag::factory()->for($property)->create(['name' => 'VIP friend']);
    Tag::factory()->for($otherProperty)->create(['name' => 'vip friend']);

    expect(fn () => Tag::factory()->for($property)->create(['name' => 'vip FRIEND']))
        ->toThrow(QueryException::class);
});

test('VIP transitions log events and refuse no-op changes', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $guest = Guest::factory()->for($property)->create(['full_name' => 'Aisyah']);

    $this->actingAs($owner)
        ->from(route('guests.notes.index', [$property->code, $guest]))
        ->post(route('guests.vip.store', [$property->code, $guest]))
        ->assertRedirect(route('guests.notes.index', [$property->code, $guest]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Aisyah is now a VIP.']);

    expect($guest->refresh()->is_vip)->toBeTrue();

    $this->post(route('guests.vip.store', [$property->code, $guest]))->assertInertiaFlash('toast.type', 'error');
    expect(Activity::query()->where('event', 'guest.vip_set')->count())->toBe(1);

    $this->delete(route('guests.vip.destroy', [$property->code, $guest]))->assertInertiaFlash('toast.type', 'success');
    $this->delete(route('guests.vip.destroy', [$property->code, $guest]))->assertInertiaFlash('toast.type', 'error');

    expect($guest->refresh()->is_vip)->toBeFalse()
        ->and(Activity::query()->where('event', 'guest.vip_removed')->count())->toBe(1);
});

test('blacklist requires reason, unblacklist clears reason, and database enforces constraint', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $guest = Guest::factory()->for($property)->create();
    $storeUrl = route('guests.blacklist.store', [$property->code, $guest]);
    $destroyUrl = route('guests.blacklist.destroy', [$property->code, $guest]);

    $this->actingAs($owner)->post($storeUrl, ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post($storeUrl, ['reason' => ['list-not-string']])->assertSessionHasErrors('reason');
    expect($guest->refresh()->blacklisted_at)->toBeNull();

    $this->post($storeUrl, ['reason' => 'Left without paying'])->assertInertiaFlash('toast.type', 'success');
    expect($guest->refresh()->blacklisted_at)->not->toBeNull()
        ->and($guest->blacklist_reason)->toBe('Left without paying')
        ->and(Activity::query()->where('event', 'guest.blacklisted')->sole()->properties['reason'])->toBe('Left without paying');

    $this->post($storeUrl, ['reason' => 'Again'])->assertInertiaFlash('toast.type', 'error');
    expect(Activity::query()->where('event', 'guest.blacklisted')->count())->toBe(1);

    $this->delete($destroyUrl)->assertInertiaFlash('toast.type', 'success');
    expect($guest->refresh()->blacklisted_at)->toBeNull()
        ->and($guest->blacklist_reason)->toBeNull()
        ->and(Activity::query()->where('event', 'guest.unblacklisted')->count())->toBe(1);

    $this->delete($destroyUrl)->assertInertiaFlash('toast.type', 'error');
    expect(Activity::query()->where('event', 'guest.unblacklisted')->count())->toBe(1);

    expect(fn () => Guest::factory()->for($property)->create([
        'blacklisted_at' => now(),
        'blacklist_reason' => null,
    ]))->toThrow(QueryException::class);
});

test('notes record author and list newest first', function () {
    $this->travelTo(now()->setTime(10, 0, 0));

    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $owner->forceFill(['name' => 'Siti Owner'])->save();
    $guest = Guest::factory()->for($property)->create();

    GuestNote::factory()->for($guest)->create(['body' => 'Older note', 'created_at' => now()->subDay()]);

    $this->actingAs($owner)
        ->post(route('guests.notes.store', [$property->code, $guest]), ['body' => 'Likes a quiet room'])
        ->assertRedirect(route('guests.notes.index', [$property->code, $guest]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Note added.']);

    $this->post(route('guests.notes.store', [$property->code, $guest]), ['body' => ''])->assertSessionHasErrors('body');
    $this->post(route('guests.notes.store', [$property->code, $guest]), ['body' => ['array']])->assertSessionHasErrors('body');

    expect($guest->notes()->count())->toBe(2)
        ->and(GuestNote::query()->where('body', 'Likes a quiet room')->sole()->author_id)->toBe($owner->id);

    $this->get(route('guests.notes.index', [$property->code, $guest]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('guests/show')
            ->where('tab', 'notes')
            ->where('notes.0.body', 'Likes a quiet room')
            ->where('notes.0.authorName', 'Siti Owner')
            ->where('notes.1.body', 'Older note'));
});

test('directory searches, filters, sorts, escapes wildcards, and paginates at 25 per page', function () {
    $property = PropertyTestHelper::createProperty();
    $otherProperty = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    $corporateTag = Tag::factory()->for($property)->create(['name' => 'Corporate']);
    $ali = Guest::factory()->for($property)->vip()->create([
        'full_name' => 'Ali Hassan',
        'email' => 'ali@example.com',
        'phone' => '+60123456789',
        'nationality_code' => 'MY',
    ]);
    $ali->tags()->attach($corporateTag);

    Guest::factory()->for($property)->blacklisted()->create([
        'full_name' => 'Budi Santoso',
        'email' => 'budi@example.com',
        'phone' => null,
        'nationality_code' => 'ID',
    ]);
    $survivor = Guest::factory()->for($property)->create([
        'full_name' => 'Chong Wei',
        'email' => 'chong@example.com',
        'nationality_code' => 'SG',
    ]);
    Guest::factory()->for($property)->create([
        'full_name' => 'Merged Guest',
        'email' => 'merged@example.com',
        'merged_into_id' => $survivor->id,
    ]);
    Guest::factory()->for($property)->anonymized()->create(['full_name' => 'Archived User #99']);
    Guest::factory()->for($otherProperty)->create(['full_name' => 'Ali Other Property']);

    $url = route('guests.index', $property->code);

    $this->actingAs($owner)->get($url)
        ->assertInertia(fn (Assert $page) => $page
            ->component('guests/index')
            ->has('guests.data', 3)
            ->where('guests.data.0.fullName', 'Ali Hassan')
            ->where('guests.data.0.tags', ['Corporate'])
            ->where('guests.data.1.isBlacklisted', true));

    // Search by email, formatted phone, and wildcard-escaped literal %
    $this->get("{$url}?filter[search]=ali@exa")->assertInertia(fn (Assert $page) => $page->has('guests.data', 1)->where('guests.data.0.fullName', 'Ali Hassan'));
    $this->get("{$url}?filter[search]=012-345")->assertInertia(fn (Assert $page) => $page->has('guests.data', 1)->where('guests.data.0.fullName', 'Ali Hassan'));
    $this->get("{$url}?filter[search]=%25")->assertInertia(fn (Assert $page) => $page->has('guests.data', 0));

    // Filters: status, tag, contact, archived
    $this->get("{$url}?filter[status]=vip")->assertInertia(fn (Assert $page) => $page->has('guests.data', 1)->where('guests.data.0.fullName', 'Ali Hassan'));
    $this->get("{$url}?filter[status]=blacklisted")->assertInertia(fn (Assert $page) => $page->has('guests.data', 1)->where('guests.data.0.fullName', 'Budi Santoso'));
    $this->get("{$url}?filter[status]=anonymized")->assertInertia(fn (Assert $page) => $page->has('guests.data', 1)->where('guests.data.0.fullName', 'Archived User #99'));
    $this->get("{$url}?filter[tag]={$corporateTag->id}")->assertInertia(fn (Assert $page) => $page->has('guests.data', 1));
    $this->get("{$url}?filter[contact]=no_phone")->assertInertia(fn (Assert $page) => $page->has('guests.data', 1)->where('guests.data.0.fullName', 'Budi Santoso'));

    // Malformed filter values never 500
    $this->get("{$url}?filter[tag]=99999999999999999999")->assertOk()->assertInertia(fn (Assert $page) => $page->has('guests.data', 0));
    $this->get("{$url}?filter[search][]=array")->assertOk();

    // Sorts
    $this->get("{$url}?sort=-full_name")->assertInertia(fn (Assert $page) => $page->where('guests.data.0.fullName', 'Chong Wei'));
    $this->get("{$url}?sort=nationality")->assertInertia(fn (Assert $page) => $page->where('guests.data.0.fullName', 'Budi Santoso'));
    $this->get("{$url}?sort=invalid_column")->assertInertia(fn (Assert $page) => $page->where('sort', 'full_name'));

    // Pagination at 25 per page
    Guest::factory()->for($property)->count(25)->create();
    $this->get($url)->assertInertia(fn (Assert $page) => $page->has('guests.data', 25)->where('guests.meta.total', 28));
});

test('directory query count stays constant as guests and tags grow', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $tags = Tag::factory()->for($property)->count(5)->create();

    $smallGuests = Guest::factory()->for($property)->count(5)->create();
    foreach ($smallGuests as $guest) {
        $guest->tags()->attach($tags->take(2)->pluck('id'));
    }

    $url = route('guests.index', $property->code);

    // Warm up permission cache
    $this->actingAs($owner)->get($url)->assertOk();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($owner)->get($url)->assertOk();
    $smallQueryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    $moreGuests = Guest::factory()->for($property)->count(20)->create();
    foreach ($moreGuests as $guest) {
        $guest->tags()->attach($tags->pluck('id'));
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($owner)->get($url)->assertOk();
    $largeQueryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($largeQueryCount)->toBe($smallQueryCount);
});

test('guest permissions are enforced and default roles hold the right grants', function () {
    $property = PropertyTestHelper::createProperty();
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $finance = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Finance);
    $housekeeping = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);
    $manager = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);
    $guest = Guest::factory()->for($property)->create();
    $code = $property->code;

    // Front desk: view + manage, not blacklist
    $this->actingAs($frontDesk);
    $this->get(route('guests.index', $code))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', true)->where('countries', fn ($c) => collect($c)->contains('value', 'MY')));
    $this->post(route('guests.store', $code), ['full_name' => 'Sara Lim'])->assertRedirect();
    $this->post(route('guests.vip.store', [$code, $guest]))->assertRedirect();
    $this->post(route('guests.blacklist.store', [$code, $guest]), ['reason' => 'No show'])->assertForbidden();
    $this->delete(route('guests.blacklist.destroy', [$code, $guest]))->assertForbidden();

    // Finance: view only
    $this->actingAs($finance);
    $this->get(route('guests.index', $code))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false)->where('countries', []));
    $this->get(route('guests.show', [$code, $guest]))->assertOk();
    $this->post(route('guests.store', $code), ['full_name' => 'Blocked'])->assertForbidden();
    $this->put(route('guests.update', [$code, $guest]), guestPayload())->assertForbidden();
    $this->post(route('guests.notes.store', [$code, $guest]), ['body' => 'Blocked'])->assertForbidden();

    // Housekeeping: no guest permissions
    $this->actingAs($housekeeping)->get(route('guests.index', $code))->assertForbidden();

    // Manager: includes blacklist
    $this->actingAs($manager)->post(route('guests.blacklist.store', [$code, $guest]), ['reason' => 'Damaged room'])->assertRedirect();
});

test('foreign-property guests and malformed or oversized guest IDs return 404', function () {
    $property = PropertyTestHelper::createProperty();
    $otherProperty = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $foreign = Guest::factory()->for($otherProperty)->create();
    $code = $property->code;

    $this->actingAs($owner);
    $this->get(route('guests.show', [$code, $foreign]))->assertNotFound();
    $this->get(route('guests.notes.index', [$code, $foreign]))->assertNotFound();
    $this->put(route('guests.update', [$code, $foreign]), guestPayload())->assertNotFound();
    $this->post(route('guests.vip.store', [$code, $foreign]))->assertNotFound();
    $this->delete(route('guests.vip.destroy', [$code, $foreign]))->assertNotFound();
    $this->post(route('guests.blacklist.store', [$code, $foreign]), ['reason' => 'x'])->assertNotFound();
    $this->delete(route('guests.blacklist.destroy', [$code, $foreign]))->assertNotFound();
    $this->post(route('guests.notes.store', [$code, $foreign]), ['body' => 'x'])->assertNotFound();

    // Malformed and oversized IDs return 404, not 500
    $this->get("/p/{$code}/guests/abc")->assertNotFound();
    $this->get("/p/{$code}/guests/99999999999999999999")->assertNotFound();
});
