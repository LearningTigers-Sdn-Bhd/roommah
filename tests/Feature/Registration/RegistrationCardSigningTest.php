<?php

declare(strict_types=1);

use App\Actions\Registration\DeleteTermsDocument;
use App\Actions\Registration\IssueRegistrationCardSigningLink;
use App\Actions\Registration\PrepareRegistrationCard;
use App\Actions\Registration\PublishRegistrationTerms;
use App\Actions\Registration\SeedRegistrationCardFields;
use App\Actions\Registration\SeedRegistrationTerms;
use App\Actions\Registration\SignRegistrationCard;
use App\Actions\Registration\VoidRegistrationCard;
use App\Data\Registration\SignRegistrationCardData;
use App\Enums\Guests\IdentityDocumentType;
use App\Enums\Property\Locale;
use App\Enums\Registration\RegistrationCardStatus;
use App\Enums\Registration\TermsDocumentKind;
use App\Enums\Staff\DefaultRoleEnum;
use App\Exceptions\ActionRefused;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCard;
use App\Models\Registration\TermsDocument;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitGuest;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Notifications\Registration\RegistrationCardLinkNotification;
use App\Services\Registration\SignatureValidator;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PropertyTestHelper;

function validPngDataUrl(int $width = 40, int $height = 20): string
{
    $image = imagecreatetruecolor($width, $height);
    $white = imagecolorallocate($image, 255, 255, 255);
    imagefill($image, 0, 0, $white);
    ob_start();
    imagepng($image);
    $bytes = (string) ob_get_clean();

    return SignatureValidator::PNG_PREFIX.base64_encode($bytes);
}

/**
 * @return array{property: Property, owner: User, reservation: Reservation, unit: ReservationUnit, unitGuest: UnitGuest, guest: Guest, idDoc: GuestIdentityDocument}
 */
function registrationCardFixture(): array
{
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    app(SeedRegistrationCardFields::class)($property);
    app(SeedRegistrationTerms::class)($property);

    $roomType = RoomType::factory()->for($property)->create(['name' => 'Deluxe King']);
    $room = Room::factory()->for($property)->for($roomType)->create(['number' => '204']);
    $guest = Guest::factory()->for($property)->create([
        'full_name' => 'Aina Rahman',
        'nationality_code' => 'MY',
        'phone' => '+60123456789',
        'email' => 'aina@example.test',
    ]);
    $idDoc = GuestIdentityDocument::factory()->for($property)->for($guest)->create([
        'type' => IdentityDocumentType::Passport,
        'number' => 'A12345678',
    ]);

    $reservation = Reservation::factory()->for($property)->create(['booker_guest_id' => $guest->id]);
    $unit = ReservationUnit::factory()->for($property)->for($reservation)->for($roomType)->create([
        'arrival_date' => '2026-10-15',
        'departure_date' => '2026-10-17',
    ]);
    UnitNight::factory()->for($unit)->create([
        'date' => '2026-10-15',
        'room_id' => $room->id,
        'amount' => '200.00',
    ]);
    UnitNight::factory()->for($unit)->create([
        'date' => '2026-10-16',
        'room_id' => $room->id,
        'amount' => '200.00',
    ]);
    $unitGuest = UnitGuest::factory()->for($unit)->for($guest)->create(['is_primary' => true]);

    return compact('property', 'owner', 'reservation', 'unit', 'unitGuest', 'guest', 'idDoc');
}

function validSignPayload(Guest $guest, GuestIdentityDocument $idDoc, array $overrides = []): array
{
    return [
        'full_name' => $guest->full_name,
        'nationality_code' => 'MY',
        'phone' => '+60123456789',
        'email' => 'aina@example.test',
        'identity_document_id' => $idDoc->id,
        'vehicle_plate' => 'WXY 1234',
        'remarks' => 'High floor please',
        'marketing_consent' => true,
        'locale' => Locale::English->value,
        'ticks' => [0, 1, 2],
        'expected_terms_id' => TermsDocument::query()->where('property_id', $guest->property_id)->where('is_default', true)
            ->firstOrFail()->versions()->where('locale', Locale::English->value)->max('id'),
        'signer_name' => 'Aina Rahman',
        'signature' => validPngDataUrl(),
        ...$overrides,
    ];
}

test('prepare is idempotent, partial unique index blocks duplicate active cards, and replacement is allowed after void', function () {
    $fx = registrationCardFixture();

    $card1 = app(PrepareRegistrationCard::class)($fx['unitGuest']);
    $card2 = app(PrepareRegistrationCard::class)($fx['unitGuest']);

    expect($card1)->not->toBeNull()
        ->and($card2?->id)->toBe($card1->id)
        ->and($card1->status)->toBe(RegistrationCardStatus::Draft);

    // DB partial unique index refuses second non-void card for same unit guest
    expect(fn () => DB::transaction(fn () => RegistrationCard::factory()->for($fx['property'])->for($fx['unitGuest'])->create([
        'status' => RegistrationCardStatus::Draft,
    ])))->toThrow(QueryException::class);

    // Voiding allows creating a replacement draft
    expect(app(VoidRegistrationCard::class)($fx['owner'], $card1, 'Guest requested reissue'))->toBeTrue();
    expect(app(VoidRegistrationCard::class)($fx['owner'], $card1, 'Second void'))->toBeFalse();

    $replacement = app(PrepareRegistrationCard::class)($fx['unitGuest']);
    expect($replacement)->not->toBeNull()
        ->and($replacement->id)->not->toBe($card1->id)
        ->and($replacement->status)->toBe(RegistrationCardStatus::Draft);
});

test('desk signing freezes snapshot, protects signed terms from deletion, and preserves snapshot after later edits', function () {
    $fx = registrationCardFixture();
    $card = app(PrepareRegistrationCard::class)($fx['unitGuest']);
    assert($card instanceof RegistrationCard);

    // Draft edit works while Draft
    $this->actingAs($fx['owner'])
        ->putJson(route('reservations.registration-cards.draft', [$fx['property'], $fx['reservation'], $card]), [
            'identity_document_id' => $fx['idDoc']->id,
            'vehicle_plate' => 'ABC 999',
            'remarks' => 'Late arrival',
        ])
        ->assertOk()
        ->assertJsonPath('card.vehiclePlate', 'ABC 999');

    // Sign at desk
    $this->actingAs($fx['owner'])
        ->postJson(
            route('reservations.registration-cards.sign', [$fx['property'], $fx['reservation'], $card]),
            validSignPayload($fx['guest'], $fx['idDoc']),
        )
        ->assertOk()
        ->assertJsonPath('card.status', RegistrationCardStatus::Signed->value);

    $card->refresh();
    $fx['guest']->refresh();

    expect($card->status)->toBe(RegistrationCardStatus::Signed)
        ->and($card->number)->not->toBeNull()
        ->and($card->signature_sha256)->not->toBeNull()
        ->and($fx['guest']->marketing_consent_at)->not->toBeNull()
        ->and($card->getFirstMedia(RegistrationCard::SIGNATURE)?->disk)->toBe('local');

    // Draft edit after signing is refused
    $this->actingAs($fx['owner'])
        ->putJson(route('reservations.registration-cards.draft', [$fx['property'], $fx['reservation'], $card]), [
            'vehicle_plate' => 'TAMPERED',
        ])
        ->assertStatus(422);

    // Re-signing an already signed card is refused
    $this->actingAs($fx['owner'])
        ->postJson(
            route('reservations.registration-cards.sign', [$fx['property'], $fx['reservation'], $card]),
            validSignPayload($fx['guest'], $fx['idDoc']),
        )
        ->assertStatus(422)
        ->assertJsonPath('code', 'card_not_draft');

    // Mutate guest, publish new terms, and check snapshot stays completely frozen
    $originalSnapshot = $card->snapshot;
    $fx['guest']->update(['full_name' => 'Completely Different Name']);
    $defaultDoc = TermsDocument::query()->where('property_id', $fx['property']->id)->where('is_default', true)->firstOrFail();
    app(PublishRegistrationTerms::class)($defaultDoc, Locale::English, $fx['owner'], "# Brand New Terms\n\n- [ ] New check.");

    expect($card->refresh()->snapshot)->toBe($originalSnapshot);

    // Custom terms document referenced by a signed card cannot be deleted
    $customDoc = TermsDocument::factory()->for($fx['property'])->create(['kind' => TermsDocumentKind::RegistrationTerms, 'name' => 'Custom']);
    $customTerms = app(PublishRegistrationTerms::class)($customDoc, Locale::English, $fx['owner'], "# Custom\n\n- [ ] OK.");
    $card->forceFill(['terms_id' => $customTerms->id])->save();
    expect(app(DeleteTermsDocument::class)($customDoc, $fx['owner']))->toBeFalse();
});

test('stale terms version and incomplete checklist are refused on signing', function () {
    $fx = registrationCardFixture();
    $card = app(PrepareRegistrationCard::class)($fx['unitGuest']);
    assert($card instanceof RegistrationCard);

    $this->actingAs($fx['owner'])->postJson(
        route('reservations.registration-cards.sign', [$fx['property'], $fx['reservation'], $card]),
        validSignPayload($fx['guest'], $fx['idDoc'], ['expected_terms_id' => null]),
    )->assertUnprocessable()->assertJsonValidationErrors('expected_terms_id');

    $this->actingAs($fx['owner'])->postJson(
        route('reservations.registration-cards.sign', [$fx['property'], $fx['reservation'], $card]),
        validSignPayload($fx['guest'], $fx['idDoc'], ['nationality_code' => '!!', 'identity_document_id' => '99999999999999999999']),
    )->assertUnprocessable()->assertJsonValidationErrors(['nationality_code', 'identity_document_id']);

    // Incomplete checklist refused
    $this->actingAs($fx['owner'])
        ->postJson(
            route('reservations.registration-cards.sign', [$fx['property'], $fx['reservation'], $card]),
            validSignPayload($fx['guest'], $fx['idDoc'], ['ticks' => [0]]),
        )
        ->assertStatus(422)
        ->assertJsonPath('code', 'incomplete_checklist');

    // Stale terms ID refused
    $this->actingAs($fx['owner'])
        ->postJson(
            route('reservations.registration-cards.sign', [$fx['property'], $fx['reservation'], $card]),
            validSignPayload($fx['guest'], $fx['idDoc'], ['expected_terms_id' => 999999]),
        )
        ->assertStatus(422)
        ->assertJsonPath('code', 'stale_terms_version');
});

test('signature validator rejects oversized, invalid base64, fake magic, corrupt PNG, and excessive dimensions', function () {
    $validator = app(SignatureValidator::class);

    // Valid PNG passes
    $valid = $validator->validate(validPngDataUrl(60, 30));
    expect($valid)->not->toBeNull()
        ->and($valid->width)->toBe(60)
        ->and($valid->height)->toBe(30);

    // Wrong prefix
    expect($validator->validate('data:image/jpeg;base64,/9j/4AAQ'))->toBeNull();

    // Oversized encoded base64 (rejected before decode)
    expect($validator->validate(SignatureValidator::PNG_PREFIX.str_repeat('A', SignatureValidator::MAX_ENCODED_CHARS + 4)))->toBeNull();

    // Invalid base64 characters
    expect($validator->validate(SignatureValidator::PNG_PREFIX.'not!valid!base64==='))->toBeNull();

    // Fake PNG magic bytes (not valid PNG)
    expect($validator->validate(SignatureValidator::PNG_PREFIX.base64_encode("\x89PNG\r\n\x1a\n".str_repeat('X', 64))))->toBeNull();

    // Corrupt / truncated PNG
    $realBytes = base64_decode(substr(validPngDataUrl(), strlen(SignatureValidator::PNG_PREFIX)), true);
    assert(is_string($realBytes));
    expect($validator->validate(SignatureValidator::PNG_PREFIX.base64_encode(substr($realBytes, 0, 32))))->toBeNull();

    // Oversized decoded PNG (> 1,000,000 bytes)
    expect($validator->validate(SignatureValidator::PNG_PREFIX.base64_encode($realBytes.str_repeat("\0", 1_000_000))))->toBeNull();

    // Crafted IHDR claiming 5000x5000 decompression bomb (rejected before GD allocation)
    $bombIhdr = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NNCCCCC', 5000, 5000, 8, 2, 0, 0, 0).pack('N', 0);
    expect($validator->validate(SignatureValidator::PNG_PREFIX.base64_encode($bombIhdr)))->toBeNull();
});

test('guest signing link is hashed, single-use, expires, invalidates on supersede or void, and never leaks token', function () {
    Notification::fake();

    $fx = registrationCardFixture();
    $card = app(PrepareRegistrationCard::class)($fx['unitGuest']);
    assert($card instanceof RegistrationCard);

    // Issue link #1 with email
    $link1 = app(IssueRegistrationCardSigningLink::class)($fx['owner'], $card, sendEmail: true);
    Notification::assertSentOnDemand(RegistrationCardLinkNotification::class);

    // Token is hashed in DB and never logged in activity
    $card->refresh();
    expect($card->signing_token_hash)->toBe(hash('sha256', $link1->token))
        ->and($card->signing_token_hash)->not->toBe($link1->token);

    $activityProps = json_encode(Activity::query()->where('event', 'registration_card.link_issued')->latest('id')->first()?->properties);
    expect((string) $activityProps)->not->toContain($link1->token);

    expect($card->signing_token_expires_at->getTimestamp())->toBe(CarbonImmutable::parse($link1->expiresAt)->getTimestamp());
    $staleCard = clone $card;
    // Issuing link #2 supersedes link #1
    $link2 = app(IssueRegistrationCardSigningLink::class)($fx['owner'], $card, sendEmail: false);
    $this->getJson(route('guest.registration-cards.show', ['token' => $link1->token]))->assertNotFound();
    $this->getJson(route('guest.registration-cards.show', ['token' => 'unknown-random-token']))->assertNotFound();

    // Simulate a request that resolved the old token immediately before replacement.
    $data = new SignRegistrationCardData(
        ['full_name' => $fx['guest']->full_name], null, $fx['idDoc']->id, null, null,
        false, Locale::English, [0, 1, 2], validPngDataUrl(), 'Aina Rahman',
    );
    expect(fn () => app(SignRegistrationCard::class)(null, $staleCard, $data))
        ->toThrow(ActionRefused::class, 'This link is no longer valid.');

    // Link #2 works for guest without auth
    $this->getJson(route('guest.registration-cards.show', ['token' => $link2->token]))
        ->assertOk()
        ->assertJsonPath('property_name', $fx['property']->name)
        ->assertJsonMissingPath('stay.rate_per_night')
        ->assertJsonMissingPath('stay.total_charges')
        ->assertJsonMissingPath('signing_token_hash');

    // Guest signs via link #2
    $this->postJson(
        route('guest.registration-cards.sign', ['token' => $link2->token]),
        validSignPayload($fx['guest'], $fx['idDoc']),
    )
        ->assertOk()
        ->assertJsonPath('signed', true);

    // Reusing link #2 after signing returns 404
    $this->getJson(route('guest.registration-cards.show', ['token' => $link2->token]))->assertNotFound();
    $this->postJson(
        route('guest.registration-cards.sign', ['token' => $link2->token]),
        validSignPayload($fx['guest'], $fx['idDoc']),
    )->assertNotFound();

    // Expired link returns 404
    expect(app(VoidRegistrationCard::class)($fx['owner'], $card, 'Reissue'))->toBeTrue();
    $card2 = app(PrepareRegistrationCard::class)($fx['unitGuest']);
    assert($card2 instanceof RegistrationCard);
    $link3 = app(IssueRegistrationCardSigningLink::class)($fx['owner'], $card2, sendEmail: false);

    $this->travel(8)->days();
    $this->getJson(route('guest.registration-cards.show', ['token' => $link3->token]))->assertNotFound();
});

test('private PDF download enforces authorization, property isolation, and signature integrity verification', function () {
    $fx = registrationCardFixture();
    $propertyB = PropertyTestHelper::createProperty(live: true);
    $ownerB = PropertyTestHelper::addStaff($propertyB, DefaultRoleEnum::Owner);
    $housekeepingA = PropertyTestHelper::addStaff($fx['property'], DefaultRoleEnum::Housekeeping);

    $card = app(PrepareRegistrationCard::class)($fx['unitGuest']);
    assert($card instanceof RegistrationCard);

    // Blank PDF works for authorized staff, 403 for unauthorized, 404 for foreign property
    $this->actingAs($fx['owner'])
        ->get(route('reservations.registration-cards.blank-pdf', [$fx['property'], $fx['reservation'], $fx['unitGuest']]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->actingAs($housekeepingA)
        ->get(route('reservations.registration-cards.blank-pdf', [$fx['property'], $fx['reservation'], $fx['unitGuest']]))
        ->assertForbidden();

    $this->actingAs($ownerB)
        ->get(route('reservations.registration-cards.blank-pdf', [$propertyB, $fx['reservation'], $fx['unitGuest']]))
        ->assertNotFound();

    // Sign the card
    $this->actingAs($fx['owner'])
        ->postJson(
            route('reservations.registration-cards.sign', [$fx['property'], $fx['reservation'], $card]),
            validSignPayload($fx['guest'], $fx['idDoc']),
        )
        ->assertOk();

    // Signed PDF downloads cleanly
    $this->actingAs($fx['owner'])
        ->get(route('reservations.registration-cards.pdf', [$fx['property'], $fx['reservation'], $card]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    // Both cached downloads and regeneration must refuse a changed signature.
    $sigMedia = $card->getFirstMedia(RegistrationCard::SIGNATURE);
    assert($sigMedia !== null);
    Storage::disk($sigMedia->disk)->put($sigMedia->getPathRelativeToRoot(), 'tampered-bytes');
    $this->actingAs($fx['owner'])
        ->get(route('reservations.registration-cards.pdf', [$fx['property'], $fx['reservation'], $card]))
        ->assertStatus(422);
    $card->clearMediaCollection(RegistrationCard::PDF);

    $this->actingAs($fx['owner'])
        ->get(route('reservations.registration-cards.pdf', [$fx['property'], $fx['reservation'], $card]))
        ->assertStatus(422);
});
