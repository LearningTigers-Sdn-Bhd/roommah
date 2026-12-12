<?php

declare(strict_types=1);

use App\Actions\Guests\MergeGuests;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Guests\GuestNote;
use App\Models\Guests\Tag;
use App\Models\Platform\Activity;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

beforeEach(function () {
    Storage::fake('local', ['serve' => true]);
});

test('merge moves notes, documents with scans, and unions tags while preserving survivor fields', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    $shared = Tag::factory()->for($property)->create(['name' => 'Corporate']);
    $onlyMerged = Tag::factory()->for($property)->create(['name' => 'Family']);

    $survivor = Guest::factory()->for($property)->create([
        'full_name' => 'Aisyah Rahman',
        'phone' => '+60123456789',
        'email' => null,
        'city' => null,
        'date_of_birth' => null,
    ]);
    $merged = Guest::factory()->for($property)->create([
        'full_name' => 'Rahman Aisyah',
        'phone' => '+60199999999',
        'email' => 'old@example.com',
        'city' => 'Penang',
        'date_of_birth' => '1990-01-01',
    ]);

    $survivor->tags()->attach($shared);
    $merged->tags()->attach([$shared->id, $onlyMerged->id]);
    GuestNote::factory()->for($merged)->count(2)->create();
    $document = GuestIdentityDocument::factory()->for($merged)->create(['number' => '900101141234']);
    $document->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection('id_front');

    $this->actingAs($owner)
        ->post(route('guests.merge.store', [$property->code, $survivor]), ['duplicate_id' => $merged->id])
        ->assertRedirect(route('guests.show', [$property->code, $survivor]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Rahman Aisyah merged into Aisyah Rahman.']);

    $survivor->refresh();
    $merged->refresh();

    expect($survivor->notes()->count())->toBe(2)
        ->and($merged->notes()->count())->toBe(0)
        ->and($survivor->documents()->pluck('id')->all())->toBe([$document->id])
        ->and($document->refresh()->hasMedia('id_front'))->toBeTrue()
        ->and($merged->documents()->count())->toBe(0)
        ->and($survivor->tags()->pluck('name')->sort()->values()->all())->toBe(['Corporate', 'Family'])
        ->and($merged->tags()->count())->toBe(0)
        ->and(GuestIdentityDocument::query()->forNumber($property->id, '900101141234')->count())->toBe(1)
        ->and($survivor->phone)->toBe('+60123456789')
        ->and($survivor->email)->toBe('old@example.com')
        ->and($survivor->city)->toBe('Penang')
        ->and($survivor->date_of_birth?->toDateString())->toBe('1990-01-01')
        ->and($merged->merged_into_id)->toBe($survivor->id)
        ->and($merged->full_name)->toBe('Rahman Aisyah')
        ->and([$merged->email, $merged->phone, $merged->city, $merged->date_of_birth, $merged->nationality_code, $merged->country_code])->each->toBeNull();

    $log = Activity::query()->where('event', 'guest.merged')->sole();
    expect($log->property_id)->toBe($property->id)
        ->and($log->subject_id)->toBe($survivor->id)
        ->and($log->properties['merged_guest_id'])->toBe($merged->id)
        ->and($log->properties['notes_moved'])->toBe(2)
        ->and($log->properties['documents_moved'])->toBe(1)
        ->and($log->properties['tags_added'])->toBe(1)
        ->and($log->properties['fields_filled'])->toBe(['email', 'date_of_birth', 'city'])
        ->and($log->properties->toJson())->not->toContain('old@example.com')
        ->and($log->properties->toJson())->not->toContain('Penang');
});

test('VIP, marketing consent, and blacklist carry over while survivor blacklist reason takes precedence', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $action = app(MergeGuests::class);

    $survivor = Guest::factory()->for($property)->create();
    $merged = Guest::factory()->for($property)->vip()->blacklisted('Left without paying')->create([
        'marketing_consent_at' => '2026-01-01 10:00:00',
    ]);

    expect($action($owner, $survivor, $merged))->toBeTrue();
    $survivor->refresh();
    $merged->refresh();

    expect($survivor->is_vip)->toBeTrue()
        ->and($survivor->blacklist_reason)->toBe('Left without paying')
        ->and($survivor->marketing_consent_at?->toDateString())->toBe('2026-01-01')
        ->and($merged->is_vip)->toBeFalse()
        ->and($merged->blacklisted_at)->toBeNull()
        ->and($merged->blacklist_reason)->toBeNull()
        ->and($merged->marketing_consent_at)->toBeNull();

    $keeper = Guest::factory()->for($property)->blacklisted('Own reason')->create();
    $other = Guest::factory()->for($property)->blacklisted('Other reason')->create();
    expect($action($owner, $keeper, $other))->toBeTrue();
    expect($keeper->refresh()->blacklist_reason)->toBe('Own reason');
});

test('earlier merge aliases repoint directly to the final survivor and GET redirects while non-GET returns 404', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $action = app(MergeGuests::class);
    [$first, $second, $third] = Guest::factory()->for($property)->count(3)->create();

    expect($action($owner, $second, $first))->toBeTrue();
    expect($action($owner, $third, $second))->toBeTrue();

    expect($first->refresh()->merged_into_id)->toBe($third->id)
        ->and($second->refresh()->merged_into_id)->toBe($third->id);

    $code = $property->code;
    $this->actingAs($owner);
    $this->get(route('guests.show', [$code, $first]))->assertRedirect(route('guests.show', [$code, $third]))->assertInertiaFlash('toast.type', 'info');
    $this->get(route('guests.notes.index', [$code, $second]))->assertRedirect(route('guests.notes.index', [$code, $third]));
    $this->get(route('guests.documents.index', [$code, $second]))->assertRedirect(route('guests.documents.index', [$code, $third]));

    $this->put(route('guests.update', [$code, $second]), ['full_name' => 'X'])->assertNotFound();
    $this->post(route('guests.vip.store', [$code, $second]))->assertNotFound();
    $this->post(route('guests.notes.store', [$code, $second]), ['body' => 'x'])->assertNotFound();
    $this->post(route('guests.merge.store', [$code, $second]), ['duplicate_id' => $third->id])->assertNotFound();
});

test('refused merges, replays, and competing merges write nothing and leave both records intact', function () {
    $property = PropertyTestHelper::createProperty();
    $otherProperty = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $action = app(MergeGuests::class);

    $a = Guest::factory()->for($property)->create(['email' => 'a@example.com']);
    $b = Guest::factory()->for($property)->create(['email' => 'b@example.com']);
    $c = Guest::factory()->for($property)->create(['email' => 'c@example.com']);
    $foreign = Guest::factory()->for($otherProperty)->create();
    $anonymized = Guest::factory()->for($property)->anonymized()->create();

    expect($action($owner, $a, $a))->toBeFalse()
        ->and($action($owner, $a, $foreign))->toBeFalse()
        ->and($action($owner, $a, $anonymized))->toBeFalse()
        ->and($action($owner, $anonymized, $a))->toBeFalse()
        ->and(Activity::query()->where('event', 'guest.merged')->count())->toBe(0);

    expect($a->refresh()->email)->toBe('a@example.com')
        ->and($b->refresh()->email)->toBe('b@example.com');

    // First merge succeeds: B -> A
    expect($action($owner, $a, $b))->toBeTrue();

    // Replay (B -> A again) and competing merges (C <- B, B <- C) are all refused cleanly
    expect($action($owner, $a, $b))->toBeFalse()
        ->and($action($owner, $c, $b))->toBeFalse()
        ->and($action($owner, $b, $c))->toBeFalse()
        ->and($b->refresh()->merged_into_id)->toBe($a->id)
        ->and($c->refresh()->merged_into_id)->toBeNull()
        ->and($c->email)->toBe('c@example.com')
        ->and(Activity::query()->where('event', 'guest.merged')->count())->toBe(1);

    // HTTP validation & refusals
    $url = route('guests.merge.store', [$property->code, $a]);
    $this->actingAs($owner);
    $this->post($url, ['duplicate_id' => $a->id])->assertInertiaFlash('toast.type', 'error');
    $this->post($url, ['duplicate_id' => $b->id])->assertInertiaFlash('toast.type', 'error');
    $this->post($url, ['duplicate_id' => $foreign->id])->assertSessionHasErrors('duplicate_id');
    $this->post($url, ['duplicate_id' => '99999999999999999999'])->assertSessionHasErrors('duplicate_id');
    $this->post($url, ['duplicate_id' => ['array']])->assertSessionHasErrors('duplicate_id');
});

test('detail page shows duplicates respecting document permission and only Owner and Manager can merge', function () {
    $property = PropertyTestHelper::createProperty();
    $otherProperty = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $manager = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $finance = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Finance);
    $housekeeping = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);

    $guest = Guest::factory()->for($property)->create(['full_name' => 'Aisyah Rahman', 'phone' => '+60123456789']);
    GuestIdentityDocument::factory()->for($guest)->create(['number' => '900101141234']);
    $byPhone = Guest::factory()->for($property)->create(['full_name' => 'Someone', 'phone' => '+60123456789', 'email' => null]);
    $byId = Guest::factory()->for($property)->create(['full_name' => 'Another', 'phone' => null, 'email' => null]);
    GuestIdentityDocument::factory()->for($byId)->create(['number' => '900101141234']);
    Guest::factory()->for($property)->create(['full_name' => 'Rahman Aisyah', 'phone' => null, 'email' => null]);

    $this->actingAs($owner)->get(route('guests.show', [$property->code, $guest]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('duplicates', 3)
            ->where('duplicates.0.isStrong', true)
            ->where('duplicates.2.fullName', 'Rahman Aisyah')
            ->where('duplicates.2.isStrong', false)
            ->where('canMerge', true));

    // Finance lacks guests.view-documents so ID-only duplicate is excluded
    $this->actingAs($finance)->get(route('guests.show', [$property->code, $guest]))
        ->assertInertia(fn (Assert $page) => $page->has('duplicates', 2)->where('canMerge', false));

    // FrontDesk, Finance, Housekeeping cannot merge
    foreach ([$frontDesk, $finance, $housekeeping] as $staff) {
        $this->actingAs($staff)
            ->post(route('guests.merge.store', [$property->code, $guest]), ['duplicate_id' => $byPhone->id])
            ->assertForbidden();
    }

    // Manager can merge
    $this->actingAs($manager)
        ->post(route('guests.merge.store', [$property->code, $guest]), ['duplicate_id' => $byPhone->id])
        ->assertInertiaFlash('toast.type', 'success');

    // Foreign survivor returns 404
    $foreign = Guest::factory()->for($otherProperty)->create();
    $this->actingAs($owner)
        ->post(route('guests.merge.store', [$property->code, $foreign]), ['duplicate_id' => $guest->id])
        ->assertNotFound();
});
