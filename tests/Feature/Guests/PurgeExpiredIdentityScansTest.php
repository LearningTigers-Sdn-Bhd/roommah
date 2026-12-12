<?php

declare(strict_types=1);

use App\Actions\Guests\PurgeExpiredIdentityScans;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\Support\PropertyTestHelper;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0, 0));
});

function propertyWithRetention(?int $days): Property
{
    $property = PropertyTestHelper::createProperty();
    $property->settings()->update(['id_document_retention_days' => $days]);

    return $property->refresh();
}

function documentWithScans(Property $property, string $uploadedAt, string $number = '900101141234'): GuestIdentityDocument
{
    $document = GuestIdentityDocument::factory()
        ->for(Guest::factory()->for($property)->create())
        ->create(['number' => $number]);

    foreach ([GuestIdentityDocument::FRONT_SCAN, GuestIdentityDocument::BACK_SCAN] as $collection) {
        $media = $document->addMedia(UploadedFile::fake()->image("{$collection}.jpg"))->toMediaCollection($collection);
        $media->forceFill(['created_at' => $uploadedAt])->save();
    }

    return $document;
}

test('scans strictly older than retention are purged while document and searchable HMAC remain', function () {
    $property = propertyWithRetention(30);
    $old = documentWithScans($property, '2026-09-01 10:00:00');
    $recent = documentWithScans($property, '2026-09-25 10:00:00', '900202252345');
    $path = $old->getFirstMedia('id_front')->getPathRelativeToRoot();

    expect(app(PurgeExpiredIdentityScans::class)())->toBe(2);

    expect($old->refresh()->media()->count())->toBe(0)
        ->and(Storage::disk('local')->exists($path))->toBeFalse()
        ->and($recent->refresh()->media()->count())->toBe(2)
        ->and(GuestIdentityDocument::query()->count())->toBe(2)
        ->and($old->number)->toBe('900101141234')
        ->and(GuestIdentityDocument::query()->forNumber($property->id, '900101141234')->count())->toBe(1);

    $log = Activity::query()->where('event', 'guest.document_scans_purged')->sole();

    expect($log->property_id)->toBe($property->id)
        ->and($log->subject_id)->toBe($old->guest_id)
        ->and($log->properties['scans_deleted'])->toBe(2)
        ->and($log->properties['document_ids'])->toBe([$old->id])
        ->and($log->properties['retention_days'])->toBe(30)
        ->and($log->properties->toJson())->not->toContain('900101');
});

test('exact retention boundary stays, one day beyond is purged, and newer replacement scan stays', function () {
    $property = propertyWithRetention(30);
    $exactBoundary = documentWithScans($property, '2026-09-10 12:00:00');
    $oneDayOver = documentWithScans($property, '2026-09-09 12:00:00', '900202252345');

    // Document with an old front scan and a newer replacement back scan
    $mixed = GuestIdentityDocument::factory()
        ->for(Guest::factory()->for($property)->create())
        ->create(['number' => '900303143456']);
    $oldFront = $mixed->addMedia(UploadedFile::fake()->image('old.jpg'))->toMediaCollection('id_front');
    $oldFront->forceFill(['created_at' => '2026-08-01 10:00:00'])->save();
    $newBack = $mixed->addMedia(UploadedFile::fake()->image('new.jpg'))->toMediaCollection('id_back');
    $newBack->forceFill(['created_at' => '2026-10-05 10:00:00'])->save();

    expect(app(PurgeExpiredIdentityScans::class)())->toBe(3);

    expect($exactBoundary->refresh()->media()->count())->toBe(2)
        ->and($oneDayOver->refresh()->media()->count())->toBe(0)
        ->and($mixed->refresh()->hasMedia('id_front'))->toBeFalse()
        ->and($mixed->hasMedia('id_back'))->toBeTrue();
});

test('blank retention keeps scans, each property uses its own threshold, and second purge is a no-op', function () {
    $keeper = propertyWithRetention(null);
    $short = propertyWithRetention(7);
    $long = propertyWithRetention(365);

    $kept = documentWithScans($keeper, '2020-01-01 10:00:00');
    $purged = documentWithScans($short, '2026-09-01 10:00:00');
    $stays = documentWithScans($long, '2026-09-01 10:00:00');

    $action = app(PurgeExpiredIdentityScans::class);

    expect($action())->toBe(2)
        ->and($kept->refresh()->media()->count())->toBe(2)
        ->and($purged->refresh()->media()->count())->toBe(0)
        ->and($stays->refresh()->media()->count())->toBe(2);

    // Second run deletes nothing and adds no extra audit entries
    expect($action())->toBe(0)
        ->and(Activity::query()->where('event', 'guest.document_scans_purged')->count())->toBe(1);
});

test('one property failing is reported while other properties continue', function () {
    $broken = propertyWithRetention(30);
    $fine = propertyWithRetention(30);
    $brokenDoc = documentWithScans($broken, '2026-09-01 10:00:00');
    $fineDoc = documentWithScans($fine, '2026-09-01 10:00:00', '900202252345');

    $brokenMedia = $brokenDoc->getFirstMedia('id_front');
    $path = $brokenMedia->getPathRelativeToRoot();
    $brokenMedia->forceFill(['disk' => 'missing_disk'])->save();

    expect(fn () => app(PurgeExpiredIdentityScans::class)())->not->toThrow(Throwable::class);
    expect($fineDoc->refresh()->media()->count())->toBe(0);
    expect(Media::query()->where('model_id', $fineDoc->id)->count())->toBe(0);
    expect($brokenDoc->refresh()->getFirstMedia('id_front'))->toBeNull()
        ->and(Storage::disk('local')->exists($path))->toBeTrue();

    $brokenMedia->refresh()->forceFill(['disk' => 'local'])->save();
    app(PurgeExpiredIdentityScans::class)();
    expect(Storage::disk('local')->exists($path))->toBeFalse()
        ->and(Media::query()->whereKey($brokenMedia->id)->exists())->toBeFalse();
});

test('purge command is scheduled nightly at 03:30 on one server', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(static fn (Event $event): bool => $event->description === 'purge-expired-identity-scans');

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('30 3 * * *')
        ->and($event->onOneServer)->toBeTrue();
});

test('property settings endpoint validates and saves id_document_retention_days', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    $this->actingAs($owner)
        ->put(route('property.settings.general.update', $property->code), [
            'id_document_retention_days' => 90,
        ])
        ->assertSessionHasNoErrors();

    expect($property->settings()->firstOrFail()->id_document_retention_days)->toBe(90);

    $this->put(route('property.settings.general.update', $property->code), [
        'id_document_retention_days' => 0,
    ])->assertSessionHasErrors('id_document_retention_days');

    $this->put(route('property.settings.general.update', $property->code), [
        'id_document_retention_days' => null,
    ])->assertSessionHasNoErrors();

    expect($property->settings()->firstOrFail()->id_document_retention_days)->toBeNull();
});
