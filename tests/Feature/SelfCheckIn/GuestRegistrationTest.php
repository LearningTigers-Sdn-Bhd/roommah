<?php

declare(strict_types=1);

use App\Actions\Registration\PublishRegistrationTerms;
use App\Actions\Registration\SeedRegistrationCardFields;
use App\Actions\Registration\SeedRegistrationTerms;
use App\Enums\Guests\IdentityDocumentType;
use App\Enums\Property\Locale;
use App\Enums\Registration\FieldVisibility;
use App\Enums\Registration\RegistrationCardField;
use App\Enums\Registration\RegistrationCardScope;
use App\Enums\Registration\RegistrationCardStatus;
use App\Enums\Registration\TermsDocumentKind;
use App\Features\SelfCheckIn;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Guests\Tag;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCard;
use App\Models\Registration\RegistrationCardFieldSetting;
use App\Models\Registration\TermsDocument;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitGuest;
use App\Models\User;
use App\Services\Registration\SignatureValidator;
use App\Services\SelfCheckIn\StayRegistration;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Pennant\Feature;
use Tests\Support\FrontDeskTestHelper;

/** @return array{property: Property, guest: Guest, unit: ReservationUnit, reservation: Reservation, terms: TermsDocument} */
function guestRegistrationFixture(): array
{
    $hotel = FrontDeskTestHelper::setupProperty();
    $property = $hotel['property'];
    Feature::for($property)->activate(SelfCheckIn::class);
    app(SeedRegistrationTerms::class)($property);
    app(SeedRegistrationCardFields::class)($property);
    $terms = TermsDocument::query()->where('property_id', $property->id)->ofKind(TermsDocumentKind::RegistrationTerms)
        ->where('is_default', true)->firstOrFail();
    $stay = FrontDeskTestHelper::createOvernightUnit(
        $property, $hotel['roomType'], $hotel['ratePlan'], $hotel['source'], '2026-06-10', '2026-06-12', $hotel['room101'],
    );
    $stay['guest']->update(['email' => 'verified@example.test', 'phone' => '+60123456789']);

    return $stay + compact('property', 'terms');
}

beforeEach(function (): void {
    $this->travelTo(now()->parse('2026-06-10 07:00:00 UTC'));
    config(['guests.index_key' => 'guest-registration-test-index-key']);
});

it('shows published terms only to the stay grant and refuses attempts to change trusted email', function (): void {
    ['property' => $property, 'guest' => $guest, 'reservation' => $reservation] = guestRegistrationFixture();
    $access = route('self-check-in.access', $property);
    $show = route('self-check-in.registration.show', $property);
    $details = route('self-check-in.registration.details', $property);

    $this->getJson($show)->assertNotFound();
    $this->postJson($details, ['full_name' => 'Unknown'])->assertNotFound();
    $this->postJson($access, ['short_code' => $reservation->short_code, 'email' => 'verified@example.test'])->assertOk();
    $this->getJson($show.'?locale=en')->assertOk()->assertJsonPath('terms.locale', 'en')
        ->assertJsonPath('primarySigned', false)->assertDontSee('verified@example.test');
    $this->postJson($details, ['email' => 'forged@example.test'])->assertUnprocessable()->assertJsonValidationErrors('email');
    expect($guest->refresh()->email)->toBe('verified@example.test');
});

it('requires a real stay-linked scan and rejects foreign document IDs and invalid identity data', function (): void {
    Storage::fake('local');
    ['property' => $property, 'guest' => $guest, 'unit' => $unit, 'reservation' => $reservation] = guestRegistrationFixture();
    $this->postJson(route('self-check-in.access', $property), ['short_code' => $reservation->short_code, 'email' => 'verified@example.test'])->assertOk();
    $other = Guest::factory()->for($property)->create();
    $document = GuestIdentityDocument::factory()->for($property)->for($other)->create();
    $identity = route('self-check-in.registration.identity', $property);
    $input = ['type' => 'passport', 'number' => 'AB 1234567', 'expires_on' => '2029-06-10'];

    $this->postJson($identity, [...$input, 'identity_document_id' => $document->id])->assertUnprocessable()->assertJsonValidationErrors('identity_document_id');
    $this->postJson($identity, ['type' => 'mykad', 'number' => 'A000', 'expires_on' => '2029-02-30'])
        ->assertUnprocessable()->assertJsonValidationErrors(['number', 'expires_on']);
    $this->post($identity, [...$input, 'front_scan' => UploadedFile::fake()->createWithContent('identity.png', 'not a PNG')])
        ->assertUnprocessable()->assertJsonValidationErrors('front_scan');
    $this->post($identity, [...$input, 'front_scan' => UploadedFile::fake()->image('identity.png', 4097, 10)])
        ->assertUnprocessable()->assertJsonValidationErrors('front_scan');
    $this->postJson($identity, $input)->assertUnprocessable()->assertJsonPath('error.code', 'identity_photo_required');
    $this->assertDatabaseMissing('guest_identity_documents', ['guest_id' => $guest->id]);

    $this->post($identity, [...$input, 'front_scan' => UploadedFile::fake()->image('identity.png')])
        ->assertOk()->assertJsonPath('identityReady', true)->assertDontSee('AB1234567')->assertDontSee('identity.png');
    $saved = $guest->documents()->sole();
    $card = RegistrationCard::query()->where('property_id', $property->id)->sole();
    expect($saved->type)->toBe(IdentityDocumentType::Passport);
    expect($card->identity_document_id)->toBe($saved->id);
    expect(app(StayRegistration::class)->identityReady($unit))->toBeTrue();
    Storage::disk('local')->assertExists($saved->getFirstMedia(GuestIdentityDocument::FRONT_SCAN)->getPathRelativeToRoot());
});

it('signs current terms once for the primary guest without erasing tags or signing for other adults', function (): void {
    Storage::fake('local');
    ['property' => $property, 'guest' => $guest, 'unit' => $unit, 'reservation' => $reservation, 'terms' => $terms] = guestRegistrationFixture();
    $property->settings()->update(['card_required_for_check_in' => true, 'registration_card_scope' => RegistrationCardScope::EveryAdult]);
    RegistrationCardFieldSetting::query()->where('property_id', $property->id)->where('field', RegistrationCardField::IdentityDocument)
        ->update(['visibility' => FieldVisibility::Optional]);
    $other = Guest::factory()->for($property)->create(['date_of_birth' => '1990-01-01']);
    $unit->guests()->save(UnitGuest::factory()->for($other)->make(['is_primary' => false]));
    $tag = Tag::factory()->for($property)->create();
    $guest->tags()->attach($tag);
    $publisher = User::factory()->create();
    $publish = app(PublishRegistrationTerms::class);
    $old = $publish($terms, Locale::English, $publisher, 'Old terms');
    $new = $publish($terms, Locale::English, $publisher, "Current terms\n\n- [ ] Confirm checkout");

    $this->postJson(route('self-check-in.access', $property), ['short_code' => $reservation->short_code, 'email' => 'verified@example.test'])->assertOk();
    $show = route('self-check-in.registration.show', $property);
    $this->getJson($show.'?locale=en')->assertOk()->assertJsonPath('staffHelpRequired', true)
        ->assertJsonPath('terms.id', $new->id)->assertJsonPath('terms.items.0.text', 'Confirm checkout');
    $this->postJson(route('self-check-in.registration.details', $property), ['phone' => '+60111222333', 'vehicle_plate' => 'TST 12'])->assertOk();
    expect($guest->refresh()->phone)->toBe('+60111222333');

    $png = UploadedFile::fake()->image('signature.png');
    $signature = SignatureValidator::PNG_PREFIX.base64_encode(file_get_contents($png->getPathname()));
    $payload = ['expected_terms_id' => $new->id, 'locale' => 'en', 'consent' => true, 'signature' => $signature, 'signer_name' => $guest->full_name, 'ticks' => [0]];
    $sign = route('self-check-in.registration.sign', $property);
    $this->postJson($sign, [...$payload, 'consent' => false])->assertUnprocessable()->assertJsonValidationErrors('consent');
    $this->postJson($sign, [...$payload, 'expected_terms_id' => $old->id])->assertUnprocessable()->assertJsonPath('error.code', 'stale_terms_version');
    $this->postJson($sign, [...$payload, 'ticks' => []])->assertUnprocessable()->assertJsonPath('error.code', 'incomplete_checklist');
    $card = RegistrationCard::query()->where('property_id', $property->id)->sole();
    expect($card->status)->toBe(RegistrationCardStatus::Draft);

    $this->postJson($sign, $payload)->assertOk()->assertJsonPath('primarySigned', true)->assertJsonPath('staffHelpRequired', true);
    $this->postJson($sign, $payload)->assertOk()->assertJsonPath('primarySigned', true);
    $signed = RegistrationCard::query()->where('property_id', $property->id)->sole();
    expect($signed->id)->toBe($card->id);
    expect($signed->terms_id)->toBe($new->id);
    expect($signed->getMedia(RegistrationCard::SIGNATURE))->toHaveCount(1);
    expect($guest->tags()->sole()->id)->toBe($tag->id);
    $this->getJson($show)->assertOk()->assertJsonMissingPath('snapshot')->assertDontSee($signed->signature_sha256);
});
