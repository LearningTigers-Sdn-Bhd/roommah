<?php

declare(strict_types=1);

use App\Actions\Guests\AddIdentityDocument;
use App\Actions\Guests\UpdateIdentityDocument;
use App\Data\Guests\IdentityDocumentInputData;
use App\Enums\Guests\IdentityDocumentType;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\User;
use App\Services\Guests\IdentityNumber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Permission;
use Tests\Support\PropertyTestHelper;

beforeEach(function () {
    Storage::fake('local', ['serve' => true]);
});

function documentPayload(array $overrides = []): array
{
    return [
        'type' => 'mykad',
        'number' => '900101-14-1234',
        'issuing_country_code' => 'MY',
        'expires_on' => '2030-01-31',
        ...$overrides,
    ];
}

function pdfScan(string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent(
        $name,
        "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF",
    );
}

function addStaffWithPermissions(Property $property, array $permissions): User
{
    $role = Role::query()->create([
        'property_id' => $property->id,
        'name' => 'Custom '.fake()->unique()->word(),
        'guard_name' => 'web',
    ]);
    $role->permissions()->attach(
        Permission::query()->whereIn('name', $permissions)->pluck('id'),
    );

    return PropertyTestHelper::addStaff($property, $role);
}

test('a document is stored encrypted with a property-scoped HMAC and scans on private disk', function () {
    $property = PropertyTestHelper::createProperty();
    $otherProperty = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $guest = Guest::factory()->for($property)->create();
    $otherGuest = Guest::factory()->for($otherProperty)->create();

    $this->actingAs($owner)
        ->post(route('guests.documents.store', [$property->code, $guest]), documentPayload([
            'front_scan' => UploadedFile::fake()->image('front.jpg'),
            'back_scan' => pdfScan('back.pdf'),
        ]))
        ->assertRedirect(route('guests.documents.index', [$property->code, $guest]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'ID document added.']);

    $document = GuestIdentityDocument::query()->sole();
    $rawNumber = DB::table('guest_identity_documents')->where('id', $document->id)->value('number');

    expect($document->number)->toBe('900101141234')
        ->and($rawNumber)->not->toContain('900101141234')
        ->and(GuestIdentityDocument::query()->forNumber($property->id, '900101-14-1234')->count())->toBe(1)
        ->and(GuestIdentityDocument::query()->forNumber($property->id, '900101141235')->count())->toBe(0)
        ->and(GuestIdentityDocument::query()->forNumber($otherProperty->id, '900101-14-1234')->count())->toBe(0)
        ->and($document->getMedia('id_front'))->toHaveCount(1)
        ->and($document->getMedia('id_back'))->toHaveCount(1);

    // Numbers can repeat on another guest (same or different property)
    $secondGuest = Guest::factory()->for($property)->create();
    $otherDoc = app(AddIdentityDocument::class)($owner, $otherGuest, new IdentityDocumentInputData(IdentityDocumentType::MyKad, '900101141234', 'MY', null));
    $samePropDoc = app(AddIdentityDocument::class)($owner, $secondGuest, new IdentityDocumentInputData(IdentityDocumentType::MyKad, '900101141234', 'MY', null));

    expect($otherDoc->number_hmac)->not->toBe($document->number_hmac)
        ->and($samePropDoc->number_hmac)->toBe($document->number_hmac)
        ->and(GuestIdentityDocument::query()->forNumber($property->id, '900101141234')->count())->toBe(2);

    $log = Activity::query()->where('event', 'guest.document_added')
        ->where('properties->document_id', $document->id)->sole();
    expect($log->property_id)->toBe($property->id)
        ->and($log->properties['type'])->toBe('mykad')
        ->and($log->properties->toJson())->not->toContain('900101');
});

test('GUEST_INDEX_KEY is required with no APP_KEY fallback and changing APP_KEY keeps HMAC stable', function () {
    $property = PropertyTestHelper::createProperty();
    $guest = Guest::factory()->for($property)->create();
    $identityNumber = app(IdentityNumber::class);

    $doc = app(AddIdentityDocument::class)(
        null,
        $guest,
        new IdentityDocumentInputData(IdentityDocumentType::MyKad, '900101-14-1234', 'MY', null),
    );
    $hmacBefore = $doc->number_hmac;

    // Changing APP_KEY leaves the lookup HMAC identical.
    $originalAppKey = config('app.key');
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    try {
        expect($identityNumber->hmac($property->id, '900101-14-1234'))->toBe($hmacBefore)
            ->and(GuestIdentityDocument::query()->forNumber($property->id, '900101141234')->count())->toBe(1);
    } finally {
        config(['app.key' => $originalAppKey]);
    }

    // Blank GUEST_INDEX_KEY refuses rather than falling back to APP_KEY.
    $originalIndexKey = config('guests.index_key');
    config(['guests.index_key' => '']);
    try {
        expect(fn () => $identityNumber->hmac($property->id, '900101141234'))
            ->toThrow(RuntimeException::class, 'GUEST_INDEX_KEY');
    } finally {
        config(['guests.index_key' => $originalIndexKey]);
    }
});

test('validation rejects invalid numbers, scans, and never flashes document numbers into old input', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $guest = Guest::factory()->for($property)->create();
    $url = route('guests.documents.store', [$property->code, $guest]);

    $this->actingAs($owner);

    // Invalid expires_on with a valid sensitive number must NOT flash `number` to _old_input
    $this->post($url, documentPayload(['number' => '900101-14-9876', 'expires_on' => 'not-a-date']))
        ->assertSessionHasErrors('expires_on');
    expect(session()->getOldInput('number'))->toBeNull();

    // Same for profile endpoint `identity_number`
    $this->put(route('guests.update', [$property->code, $guest]), [
        'full_name' => '',
        'identity_type' => 'mykad',
        'identity_number' => '900101-14-9876',
    ])->assertSessionHasErrors('full_name');
    expect(session()->getOldInput('identity_number'))->toBeNull();

    $this->post($url, documentPayload(['number' => '12345']))->assertSessionHasErrors('number');
    $this->post($url, documentPayload(['type' => 'passport', 'number' => 'A1']))->assertSessionHasErrors('number');
    $this->post($url, documentPayload(['type' => 'passport', 'number' => 'a 1234567', 'issuing_country_code' => null]))->assertSessionHasNoErrors();
    expect(GuestIdentityDocument::query()->sole()->number)->toBe('A1234567')
        ->and(GuestIdentityDocument::query()->sole()->issuing_country_code)->toBeNull();

    $this->post($url, documentPayload(['type' => 'bogus']))->assertSessionHasErrors('type');
    $this->post($url, documentPayload(['number' => ['array-not-string']]))->assertSessionHasErrors('number');
    $this->post($url, documentPayload(['issuing_country_code' => 'ZZ']))->assertSessionHasErrors('issuing_country_code');
    $this->post($url, documentPayload(['front_scan' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain')]))->assertSessionHasErrors('front_scan');
    $this->post($url, documentPayload(['back_scan' => UploadedFile::fake()->image('big.jpg')->size(10241)]))->assertSessionHasErrors('back_scan');
    expect(GuestIdentityDocument::query()->count())->toBe(1);
});

test('MyKad defaults to issuing country MY while passport and other may have none', function () {
    $property = PropertyTestHelper::createProperty();
    $guest = Guest::factory()->for($property)->create();
    $add = app(AddIdentityDocument::class);

    $mykad = $add(null, $guest, new IdentityDocumentInputData(IdentityDocumentType::MyKad, '900101141234', null, null));
    $passport = $add(null, $guest, new IdentityDocumentInputData(IdentityDocumentType::Passport, 'A1234567', null, null));
    $other = $add(null, $guest, new IdentityDocumentInputData(IdentityDocumentType::Other, 'ID9988', null, null));

    expect($mykad->issuing_country_code)->toBe('MY')
        ->and($passport->issuing_country_code)->toBeNull()
        ->and($other->issuing_country_code)->toBeNull();

    app(UpdateIdentityDocument::class)(null, $passport, new IdentityDocumentInputData(IdentityDocumentType::MyKad, '900101141235', null, null));
    expect($passport->refresh()->issuing_country_code)->toBe('MY');
});

test('updating replaces scans after commit, removes old files, and rolls back safely on failure', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $guest = Guest::factory()->for($property)->create();
    $document = GuestIdentityDocument::factory()->for($guest)->create(['number' => '900101141234']);

    $oldFront = $document->addMedia(UploadedFile::fake()->image('old-front.jpg'))->toMediaCollection('id_front');
    $oldBack = $document->addMedia(UploadedFile::fake()->image('old-back.jpg'))->toMediaCollection('id_back');
    $oldFrontPath = $oldFront->getPathRelativeToRoot();
    $oldBackPath = $oldBack->getPathRelativeToRoot();

    // Simulate a transaction failure during update: previous scan must survive and new scan must be cleaned up.
    Activity::creating(static function (): never {
        throw new RuntimeException('Simulated activity failure');
    });

    try {
        expect(fn () => app(UpdateIdentityDocument::class)(
            $owner,
            $document,
            new IdentityDocumentInputData(IdentityDocumentType::Passport, 'K9999999', 'SG', null),
            UploadedFile::fake()->image('aborted-front.jpg'),
        ))->toThrow(RuntimeException::class, 'Simulated activity failure');
    } finally {
        Activity::flushEventListeners();
    }

    expect($document->refresh()->number)->toBe('900101141234')
        ->and(Media::query()->whereKey($oldFront->id)->exists())->toBeTrue()
        ->and(Storage::disk('local')->exists($oldFrontPath))->toBeTrue()
        ->and(Media::query()->count())->toBe(2)
        ->and(count(Storage::disk('local')->allFiles()))->toBe(2);

    // Retry succeeds: replaces front scan, removes back scan, cleans up old files after commit.
    $this->actingAs($owner)
        ->put(route('guests.documents.update', [$property->code, $guest, $document]), documentPayload([
            'type' => 'passport',
            'number' => 'k1234567',
            'front_scan' => UploadedFile::fake()->image('new-front.jpg'),
            'remove_back_scan' => true,
        ]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'ID document saved.']);

    $document->refresh();
    expect($document->number)->toBe('K1234567')
        ->and($document->getMedia('id_front'))->toHaveCount(1)
        ->and(Media::query()->whereKey($oldFront->id)->exists())->toBeFalse()
        ->and(Storage::disk('local')->exists($oldFrontPath))->toBeFalse()
        ->and(Storage::disk('local')->exists($oldBackPath))->toBeFalse()
        ->and($document->hasMedia('id_back'))->toBeFalse()
        ->and(GuestIdentityDocument::query()->forNumber($property->id, 'k1234567')->count())->toBe(1)
        ->and(GuestIdentityDocument::query()->forNumber($property->id, '900101141234')->count())->toBe(0);
});

test('removing a document deletes its row, HMAC, and scan files', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $guest = Guest::factory()->for($property)->create();
    $document = GuestIdentityDocument::factory()->for($guest)->create(['number' => '900101141234']);
    $media = $document->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection('id_front');
    $path = $media->getPathRelativeToRoot();

    $this->actingAs($owner)
        ->delete(route('guests.documents.destroy', [$property->code, $guest, $document]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'ID document removed.']);

    expect(GuestIdentityDocument::query()->count())->toBe(0)
        ->and(Media::query()->count())->toBe(0)
        ->and(Storage::disk('local')->exists($path))->toBeFalse()
        ->and(Activity::query()->where('event', 'guest.document_removed')->count())->toBe(1);
});

test('ordinary props show only masked numbers, while reveal and private scan stream require logging', function () {
    $this->travelTo(now()->setDate(2026, 12, 12));
    Log::spy();

    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $guest = Guest::factory()->for($property)->create();
    $document = GuestIdentityDocument::factory()->for($guest)->create([
        'type' => IdentityDocumentType::MyKad,
        'number' => '900101141234',
        'expires_on' => '2020-01-01',
    ]);
    $document->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection('id_front');

    $page = $this->actingAs($owner)->get(route('guests.documents.index', [$property->code, $guest]));
    $page->assertInertia(fn (Assert $p) => $p
        ->component('guests/show')
        ->where('tab', 'documents')
        ->where('documents.0.maskedNumber', '•••• 1234')
        ->where('documents.0.number', null)
        ->where('documents.0.isExpired', true)
        ->where('canViewDocuments', true));
    expect($page->getContent())->not->toContain('900101141234')->not->toContain('900101-14-1234');

    // Reveal logs access and returns formatted number
    $this->postJson(route('guests.documents.reveal', [$property->code, $guest, $document]))
        ->assertOk()
        ->assertExactJson(['number' => '900101-14-1234']);

    $revealLog = Activity::query()->where('event', 'guest.document_number_viewed')->sole();
    expect($revealLog->properties['document_id'])->toBe($document->id)
        ->and($revealLog->properties->toJson())->not->toContain('900101');

    // Private scan stream logs access and sends Cache-Control: no-store
    $scanResponse = $this->get(route('guests.documents.scan', [$property->code, $guest, $document, 'front']))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');
    expect((string) $scanResponse->headers->get('Cache-Control'))->toContain('no-store');
    expect(Activity::query()->where('event', 'guest.document_scan_viewed')->sole()->properties['scan'])->toBe('id_front');

    // Missing scan or invalid side returns 404 without logging
    $this->get(route('guests.documents.scan', [$property->code, $guest, $document, 'back']))->assertNotFound();
    $this->get("/p/{$property->code}/guests/{$guest->id}/documents/{$document->id}/scans/side")->assertNotFound();
    expect(Activity::query()->where('event', 'guest.document_scan_viewed')->count())->toBe(1);

    Log::shouldNotHaveReceived('info', fn ($msg) => str_contains((string) $msg, '900101141234'));
});

test('directory exact ID search works only for staff with guests.view-documents', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $viewerOnly = addStaffWithPermissions($property, [PermissionEnum::GuestsView->value]);
    $guest = Guest::factory()->for($property)->create();
    GuestIdentityDocument::factory()->for($guest)->create(['number' => '900101141234']);
    Guest::factory()->for($property)->create();

    $url = "/p/{$property->code}/guests/document-search";
    $foreign = Guest::factory()->create();
    GuestIdentityDocument::factory()->for($foreign)->create(['number' => '900101141234']);
    $lookup = ['number' => '900101-14-1234'];
    $response = $this->actingAs($owner)->postJson($url, $lookup)
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $guest->id);
    expect($response->getContent())->not->toContain($lookup['number'])->not->toContain('900101141234');
    $this->postJson($url, ['number' => ['invalid']])->assertUnprocessable()->assertJsonValidationErrors('number');
    $this->actingAs($viewerOnly)->postJson($url, $lookup)->assertForbidden();
});

test('profile endpoint supports manual MyKad entry and enforces guests.view-documents for document writes', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $manageOnly = addStaffWithPermissions($property, [PermissionEnum::GuestsView->value, PermissionEnum::GuestsManage->value]);
    $guest = Guest::factory()->for($property)->create(['full_name' => 'Original Name']);

    // Staff without guests.view-documents is forbidden when sending identity fields
    $this->actingAs($manageOnly)
        ->put(route('guests.update', [$property->code, $guest]), [
            'full_name' => 'Changed',
            'identity_type' => 'mykad',
            'identity_number' => '900101-14-1234',
        ])
        ->assertForbidden();

    expect($guest->refresh()->full_name)->toBe('Original Name')
        ->and(GuestIdentityDocument::query()->count())->toBe(0);

    // Owner with both permissions succeeds
    $this->actingAs($owner)
        ->put(route('guests.update', [$property->code, $guest]), [
            'full_name' => 'Updated Name',
            'identity_type' => 'mykad',
            'identity_number' => '900101-14-1234',
            'identity_photo' => UploadedFile::fake()->image('portrait.jpg'),
        ])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.type', 'success');

    $doc = $guest->documents()->sole();
    expect($doc->number)->toBe('900101141234')
        ->and($doc->issuing_country_code)->toBe('MY')
        ->and($doc->hasMedia('id_front'))->toBeTrue();
});

test('document permissions, nested ownership, closed guests, and malformed IDs are enforced', function () {
    $property = PropertyTestHelper::createProperty();
    $otherProperty = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $viewDocsOnly = addStaffWithPermissions($property, [PermissionEnum::GuestsViewDocuments->value]);
    $finance = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Finance);

    $guestA = Guest::factory()->for($property)->create();
    $guestB = Guest::factory()->for($property)->create();
    $docA = GuestIdentityDocument::factory()->for($guestA)->create(['number' => '900101141234']);
    $docB = GuestIdentityDocument::factory()->for($guestB)->create(['number' => '900202142345']);

    $foreignGuest = Guest::factory()->for($otherProperty)->create();
    $foreignDoc = GuestIdentityDocument::factory()->for($foreignGuest)->create();

    $code = $property->code;

    // Finance cannot view or write documents
    $this->actingAs($finance);
    $this->get(route('guests.documents.index', [$code, $guestA]))->assertForbidden();
    $this->postJson(route('guests.documents.reveal', [$code, $guestA, $docA]))->assertForbidden();
    $this->get(route('guests.documents.scan', [$code, $guestA, $docA, 'front']))->assertForbidden();
    $this->post(route('guests.documents.store', [$code, $guestA]), documentPayload())->assertForbidden();
    $this->put(route('guests.documents.update', [$code, $guestA, $docA]), documentPayload())->assertForbidden();
    $this->delete(route('guests.documents.destroy', [$code, $guestA, $docA]))->assertForbidden();

    // view-documents alone can view & reveal, cannot write
    $this->actingAs($viewDocsOnly);
    $this->get(route('guests.documents.index', [$code, $guestA]))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('documentFormOptions', null));
    $this->postJson(route('guests.documents.reveal', [$code, $guestA, $docA]))->assertOk();
    $this->post(route('guests.documents.store', [$code, $guestA]), documentPayload())->assertForbidden();
    $this->put(route('guests.documents.update', [$code, $guestA, $docA]), documentPayload())->assertForbidden();
    $this->delete(route('guests.documents.destroy', [$code, $guestA, $docA]))->assertForbidden();

    // Nested ownership: valid document ID paired with wrong guest (same property) or foreign property -> 404
    $this->actingAs($owner);
    $this->postJson(route('guests.documents.reveal', [$code, $guestA, $docB]))->assertNotFound();
    $this->put(route('guests.documents.update', [$code, $guestA, $docB]), documentPayload())->assertNotFound();
    $this->delete(route('guests.documents.destroy', [$code, $guestA, $docB]))->assertNotFound();
    $this->postJson(route('guests.documents.reveal', [$code, $guestA, $foreignDoc]))->assertNotFound();
    $this->get(route('guests.documents.index', [$code, $foreignGuest]))->assertNotFound();

    // Malformed & oversized document IDs -> 404
    $this->postJson("/p/{$code}/guests/{$guestA->id}/documents/abc/reveal")->assertNotFound();
    $this->postJson("/p/{$code}/guests/{$guestA->id}/documents/99999999999999999999/reveal")->assertNotFound();

    // Anonymized & merged guests refuse document mutations
    $anonymized = Guest::factory()->for($property)->anonymized()->create();
    $anonDoc = GuestIdentityDocument::factory()->for($anonymized)->create();
    $this->post(route('guests.documents.store', [$code, $anonymized]), documentPayload())->assertInertiaFlash('toast.type', 'error');
    $this->put(route('guests.documents.update', [$code, $anonymized, $anonDoc]), documentPayload())->assertInertiaFlash('toast.type', 'error');
    $this->delete(route('guests.documents.destroy', [$code, $anonymized, $anonDoc]))->assertInertiaFlash('toast.type', 'error');

    $merged = Guest::factory()->for($property)->create(['merged_into_id' => $guestA->id]);
    $this->post(route('guests.documents.store', [$code, $merged]), documentPayload())->assertNotFound();
});

test('identity scans always use private storage and an opaque media name', function () {
    config(['media-library.disk_name' => 'public']);
    Storage::fake('public');
    $guest = Guest::factory()->create();
    $doc = app(AddIdentityDocument::class)(null, $guest, new IdentityDocumentInputData(IdentityDocumentType::Passport, 'SYN12345', null, null), pdfScan('SYN12345.pdf'));
    $media = $doc->getFirstMedia('id_front');
    expect($media->disk)->toBe('local')
        ->and($media->name)->not->toContain('SYN12345')
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('rolling back a profile transaction also removes its newly uploaded document scans', function () {
    $guest = Guest::factory()->create();
    DB::beginTransaction();
    try {
        app(AddIdentityDocument::class)(null, $guest, new IdentityDocumentInputData(IdentityDocumentType::Passport, 'SYN12345', null, null), pdfScan('scan.pdf'));
        expect(Storage::disk('local')->allFiles())->toHaveCount(1);
    } finally {
        DB::rollBack();
    }
    expect($guest->documents()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBeEmpty();
});

test('masking a minimum-length document never displays its full number', function () {
    expect((new IdentityNumber)->mask('X987'))->not->toContain('X987');
});

test('existing identity media are moved to private storage without changing the scan or other collections', function () {
    Storage::fake('public');
    $guest = Guest::factory()->create();
    $doc = GuestIdentityDocument::factory()->for($guest)->create();
    $media = $doc->addMedia(pdfScan('SYN12345.pdf'))->usingFileName('opaque.pdf')->toMediaCollection('id_front', 'public');
    $path = $media->getPathRelativeToRoot();
    $bytes = Storage::disk('public')->get($path);
    $migration = require database_path('migrations/2026_12_12_020113_protect_existing_guest_scan_media.php');
    $migration->up();
    $migration->up();
    expect($media->refresh()->disk)->toBe('local')
        ->and($media->name)->not->toContain('SYN12345')
        ->and(Storage::disk('public')->exists($path))->toBeFalse()
        ->and(Storage::disk('local')->get($path))->toBe($bytes);
});
