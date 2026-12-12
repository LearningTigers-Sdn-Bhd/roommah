<?php

declare(strict_types=1);

use App\Actions\Guests\AddGuestNote;
use App\Actions\Guests\AddIdentityDocument;
use App\Actions\Guests\AnonymizeGuest;
use App\Actions\Guests\BlacklistGuest;
use App\Actions\Guests\MergeGuests;
use App\Actions\Guests\SetVip;
use App\Actions\Guests\UpdateGuest;
use App\Data\Guests\IdentityDocumentInputData;
use App\Enums\Guests\IdentityDocumentType;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Guests\GuestNote;
use App\Models\Guests\Tag;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Services\Guests\GuestMatcher;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\Support\PropertyTestHelper;

beforeEach(function () {
    Storage::fake('local', ['serve' => true]);
    $this->travelTo(now()->setDate(2026, 12, 12)->setTime(10, 0, 0));
});

function fullPersonalGuest(Property $property): Guest
{
    $guest = Guest::factory()->for($property)->vip()->create([
        'full_name' => 'Aisyah binti Rahman',
        'email' => 'aisyah@example.com',
        'phone' => '+60123456789',
        'date_of_birth' => '1990-01-01',
        'gender' => 'female',
        'preferred_locale' => 'ms',
        'address_line1' => '12 Jalan Bukit Bintang',
        'address_line2' => 'Unit 4A',
        'city' => 'Kuala Lumpur',
        'state' => 'Wilayah Persekutuan',
        'postal_code' => '55100',
        'country_code' => 'MY',
        'marketing_consent_at' => now(),
    ]);

    $guest->tags()->attach(Tag::factory()->for($property)->create(['name' => 'Corporate']));
    GuestNote::factory()->for($guest)->count(2)->create();
    $document = GuestIdentityDocument::factory()->for($guest)->create(['number' => '900101141234']);
    $document->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection('id_front');

    return $guest;
}

test('anonymizing clears personal data, files, lookup, activity reasons, and merged alias names while keeping record', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    $guest = fullPersonalGuest($property);
    $originalCreatedAt = $guest->created_at;
    $scanPath = GuestIdentityDocument::query()->sole()->getFirstMedia('id_front')->getPathRelativeToRoot();
    $tag = Tag::query()->sole();

    // Blacklist an alias guest, merge it into $guest, then blacklist $guest as well
    $alias = Guest::factory()->for($property)->create(['full_name' => 'Aisyah Duplicate Alias']);
    app(BlacklistGuest::class)($owner, $alias, 'Alias incident naming Mr Tan');
    app(MergeGuests::class)($owner, $guest, $alias);

    $this->actingAs($owner)
        ->post(route('guests.anonymize.store', [$property->code, $guest]), ['confirmation' => ' Confirm '])
        ->assertRedirect(route('guests.show', [$property->code, $guest]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Aisyah binti Rahman archived.']);

    $guest->refresh();
    $alias->refresh();

    // Guest row kept with ID, property, created_at; personal data wiped
    expect($guest->property_id)->toBe($property->id)
        ->and($guest->created_at?->toIso8601String())->toBe($originalCreatedAt?->toIso8601String())
        ->and($guest->anonymized_at)->not->toBeNull()
        ->and($guest->full_name)->toBe("Archived User #{$guest->id}")
        ->and($guest->name_key)->toBe("{$guest->id} archived user")
        ->and($guest->is_vip)->toBeFalse()
        ->and([
            $guest->email,
            $guest->phone,
            $guest->date_of_birth,
            $guest->gender,
            $guest->preferred_locale,
            $guest->nationality_code,
            $guest->address_line1,
            $guest->address_line2,
            $guest->city,
            $guest->state,
            $guest->postal_code,
            $guest->country_code,
            $guest->blacklisted_at,
            $guest->blacklist_reason,
            $guest->marketing_consent_at,
        ])->each->toBeNull()
        ->and($guest->notes()->count())->toBe(0)
        ->and($guest->tags()->count())->toBe(0)
        ->and($tag->refresh()->name)->toBe('Corporate')
        ->and(GuestIdentityDocument::query()->count())->toBe(0)
        ->and(Media::query()->count())->toBe(0)
        ->and(Storage::disk('local')->exists($scanPath))->toBeFalse();

    // Merged alias name scrubbed, redirect still resolves cleanly without leaking personal name
    expect($alias->full_name)->toBe("Archived User #{$alias->id}")
        ->and($alias->name_key)->toBe("{$alias->id} archived user")
        ->and($alias->merged_into_id)->toBe($guest->id);

    $this->get(route('guests.show', [$property->code, $alias]))
        ->assertRedirect(route('guests.show', [$property->code, $guest]))
        ->assertInertiaFlash('toast', [
            'type' => 'info',
            'message' => "Archived User #{$alias->id} was merged into Archived User #{$guest->id}.",
        ]);

    // Earlier blacklist activity entries on alias/guest have `reason` removed
    $blacklistActivity = Activity::query()->where('event', 'guest.blacklisted')->sole();
    expect($blacklistActivity->properties->has('reason'))->toBeFalse()
        ->and($blacklistActivity->properties->toJson())->not->toContain('Mr Tan');

    // Value-free anonymize audit entry
    $anonLog = Activity::query()->where('event', 'guest.anonymized')->sole();
    expect($anonLog->property_id)->toBe($property->id)
        ->and($anonLog->properties['notes_removed'])->toBe(2)
        ->and($anonLog->properties['documents_removed'])->toBe(1)
        ->and($anonLog->properties['aliases_scrubbed'])->toBe(1)
        ->and($anonLog->properties->toJson())->not->toContain('Aisyah')
        ->and($anonLog->properties->toJson())->not->toContain('900101');

    // Lookup, matching, directory, and read-only detail page
    expect(GuestIdentityDocument::query()->forNumber($property->id, '900101141234')->count())->toBe(0)
        ->and(app(GuestMatcher::class)->find($property, name: 'Aisyah binti Rahman', email: 'aisyah@example.com', phone: '+60123456789', idNumbers: ['900101141234'], includeIdNumbers: true))->toBe([]);

    $this->get(route('guests.index', $property->code))
        ->assertInertia(fn (Assert $page) => $page->has('guests.data', 0)->where('canAnonymize', true));

    $this->get(route('guests.index', $property->code).'?filter[status]=anonymized')
        ->assertInertia(fn (Assert $page) => $page->has('guests.data', 1)->where('guests.data.0.id', $guest->id)->where('guests.data.0.isAnonymized', true));

    $this->get(route('guests.show', [$property->code, $guest]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('guest.fullName', "Archived User #{$guest->id}")
            ->where('guest.anonymizedAt', '2026-12-12')
            ->where('formOptions', null));
});

test('destructive confirmation is validated strictly on the server', function (mixed $confirmation) {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $guest = Guest::factory()->for($property)->create(['full_name' => 'Keep Me']);

    $this->actingAs($owner)
        ->post(route('guests.anonymize.store', [$property->code, $guest]), ['confirmation' => $confirmation])
        ->assertSessionHasErrors('confirmation');

    expect($guest->refresh()->anonymized_at)->toBeNull()
        ->and($guest->full_name)->toBe('Keep Me')
        ->and(Activity::query()->where('event', 'guest.anonymized')->count())->toBe(0);
})->with([
    'missing' => [null],
    'empty' => [''],
    'lowercase' => ['confirm'],
    'uppercase' => ['CONFIRM'],
    'wrong word' => ['Archive'],
    'array' => [['Confirm']],
]);

test('only Owner can anonymize, foreign property returns 404, and repeat or merged requests are refused', function () {
    $property = PropertyTestHelper::createProperty();
    $otherProperty = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $guest = Guest::factory()->for($property)->create();

    foreach ([DefaultRoleEnum::Manager, DefaultRoleEnum::FrontDesk, DefaultRoleEnum::Finance, DefaultRoleEnum::Housekeeping] as $role) {
        $staff = PropertyTestHelper::addStaff($property, $role);
        $this->actingAs($staff)
            ->post(route('guests.anonymize.store', [$property->code, $guest]), ['confirmation' => 'Confirm'])
            ->assertForbidden();
    }

    expect($guest->refresh()->anonymized_at)->toBeNull();

    // Foreign property returns 404
    $foreign = Guest::factory()->for($otherProperty)->create();
    $this->actingAs($owner)
        ->post(route('guests.anonymize.store', [$property->code, $foreign]), ['confirmation' => 'Confirm'])
        ->assertNotFound();

    // Merged guest returns 404 on HTTP and false in Action
    $survivor = Guest::factory()->for($property)->create();
    $merged = Guest::factory()->for($property)->create(['merged_into_id' => $survivor->id]);
    $this->post(route('guests.anonymize.store', [$property->code, $merged]), ['confirmation' => 'Confirm'])->assertNotFound();
    expect(app(AnonymizeGuest::class)($owner, $merged))->toBeFalse();

    // First anonymize succeeds; repeat is refused cleanly
    $this->post(route('guests.anonymize.store', [$property->code, $guest]), ['confirmation' => 'Confirm'])
        ->assertInertiaFlash('toast.type', 'success');
    $this->post(route('guests.anonymize.store', [$property->code, $guest]), ['confirmation' => 'Confirm'])
        ->assertInertiaFlash('toast.type', 'error');

    expect(Activity::query()->where('event', 'guest.anonymized')->count())->toBe(1);
});

test('writes racing with anonymization using a stale model instance cannot recreate personal data', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $guest = Guest::factory()->for($property)->create(['full_name' => 'Racing Guest']);
    $other = Guest::factory()->for($property)->create();

    // Simulate a concurrent request that loaded $staleGuest before anonymization committed
    $staleGuest = Guest::query()->findOrFail($guest->id);

    expect(app(AnonymizeGuest::class)($owner, $guest))->toBeTrue();

    // Every write action locks and re-checks the row, refusing to recreate personal data
    expect(app(UpdateGuest::class)($owner, $staleGuest, ['full_name' => 'Recreated Name', 'email' => 'leak@example.com'], ['VIP']))->toBeFalse()
        ->and(app(SetVip::class)($owner, $staleGuest, true))->toBeFalse()
        ->and(app(BlacklistGuest::class)($owner, $staleGuest, 'Stale reason'))->toBeFalse()
        ->and(app(AddGuestNote::class)($owner, $staleGuest, 'Stale note'))->toBeNull()
        ->and(app(AddIdentityDocument::class)($owner, $staleGuest, new IdentityDocumentInputData(IdentityDocumentType::Passport, 'A1234567', null, null)))->toBeNull()
        ->and(app(MergeGuests::class)($owner, $staleGuest, $other))->toBeFalse()
        ->and(app(MergeGuests::class)($owner, $other, $staleGuest))->toBeFalse();

    $guest->refresh();
    expect($guest->full_name)->toBe("Archived User #{$guest->id}")
        ->and($guest->email)->toBeNull()
        ->and($guest->is_vip)->toBeFalse()
        ->and($guest->blacklisted_at)->toBeNull()
        ->and($guest->notes()->count())->toBe(0)
        ->and($guest->tags()->count())->toBe(0)
        ->and($guest->documents()->count())->toBe(0);
});
