<?php

declare(strict_types=1);

use App\Actions\BusinessDates\OpenBusinessDate;
use App\Actions\FrontDesk\CheckInUnit;
use App\Actions\Registration\PrepareRegistrationCard;
use App\Actions\Registration\SeedRegistrationCardFields;
use App\Actions\Registration\SeedRegistrationTerms;
use App\Actions\Registration\SignRegistrationCard;
use App\Actions\Registration\VoidRegistrationCard;
use App\Data\Registration\SignRegistrationCardData;
use App\Enums\Property\Locale;
use App\Enums\Registration\RegistrationCardScope;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Folio\Folio;
use App\Models\Guests\Guest;
use App\Models\Payments\Payment;
use App\Models\Registration\RegistrationCard;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitGuest;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Registration\SignatureValidator;
use Carbon\CarbonImmutable;
use Tests\Support\PropertyTestHelper;

function makeSmallPng(): string
{
    $image = imagecreatetruecolor(20, 10);
    $white = imagecolorallocate($image, 255, 255, 255);
    imagefill($image, 0, 0, $white);
    ob_start();
    imagepng($image);
    $bytes = (string) ob_get_clean();

    return SignatureValidator::PNG_PREFIX.base64_encode($bytes);
}

function signCardFor(UnitGuest $unitGuest, User $actor): RegistrationCard
{
    $card = app(PrepareRegistrationCard::class)($unitGuest);
    assert($card instanceof RegistrationCard);

    return app(SignRegistrationCard::class)($actor, $card, new SignRegistrationCardData(
        profile: ['full_name' => $unitGuest->guest->full_name],
        identity: null,
        identityDocumentId: null,
        vehiclePlate: null,
        remarks: null,
        marketingConsent: false,
        locale: Locale::English,
        ticks: [0, 1, 2],
        signature: makeSmallPng(),
        signerName: $unitGuest->guest->full_name,
    ));
}

test('check-in enforces PrimaryOnly and EveryAdult scopes, excludes known minors, requires unknown DOB, and ignores void cards', function () {
    $this->travelTo('2026-10-15 14:00:00');

    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    app(OpenBusinessDate::class)($property, CarbonImmutable::parse('2026-10-15'));
    app(SeedRegistrationCardFields::class)($property);
    app(SeedRegistrationTerms::class)($property);

    $roomType = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->for($roomType)->create(['number' => '101']);

    $primaryGuest = Guest::factory()->for($property)->create(['full_name' => 'Primary Adult', 'date_of_birth' => '1990-01-01', 'nationality_code' => 'MY']);
    $minorGuest = Guest::factory()->for($property)->create(['full_name' => 'Young Minor', 'date_of_birth' => '2015-05-01', 'nationality_code' => 'MY']);
    $unknownDobGuest = Guest::factory()->for($property)->create(['full_name' => 'Unknown DOB Adult', 'date_of_birth' => null, 'nationality_code' => 'MY']);

    $reservation = Reservation::factory()->for($property)->create(['booker_guest_id' => $primaryGuest->id]);
    $unit = ReservationUnit::factory()->for($property)->for($reservation)->for($roomType)->create([
        'arrival_date' => '2026-10-15',
        'departure_date' => '2026-10-16',
    ]);
    UnitNight::factory()->for($unit)->create(['date' => '2026-10-15', 'room_id' => $room->id, 'base_amount' => '150.00', 'amount' => '150.00']);
    Folio::factory()->for($property)->for($reservation)->create();

    $ugPrimary = UnitGuest::factory()->for($unit)->for($primaryGuest)->create(['is_primary' => true]);
    UnitGuest::factory()->for($unit)->for($minorGuest)->create(['is_primary' => false]);
    $ugUnknown = UnitGuest::factory()->for($unit)->for($unknownDobGuest)->create(['is_primary' => false]);

    // 1. Disabled -> check-in requirement not blocking (verified via CheckInGuards)
    $property->settings->update([
        'card_required_for_check_in' => true,
        'registration_card_scope' => RegistrationCardScope::PrimaryOnly,
    ]);

    // PrimaryOnly without card -> refused
    $refused = app(CheckInUnit::class)($owner, $unit);
    expect($refused->isRefused())->toBeTrue()
        ->and($refused->refusal)->toBe('card_missing')
        ->and($unit->refresh()->status)->toBe(UnitStatus::Confirmed);

    // Sign primary card, then void it -> void card does NOT satisfy requirement
    $primaryCard = signCardFor($ugPrimary, $owner);
    app(VoidRegistrationCard::class)($owner, $primaryCard, 'Mistake');

    $refusedAfterVoid = app(CheckInUnit::class)($owner, $unit);
    expect($refusedAfterVoid->isRefused())->toBeTrue()
        ->and($refusedAfterVoid->refusal)->toBe('card_missing');

    // Re-sign primary card -> under EveryAdult, unknown DOB adult still blocks, minor does NOT
    signCardFor($ugPrimary, $owner);
    $property->settings->update(['registration_card_scope' => RegistrationCardScope::EveryAdult]);

    $refusedUnknownDob = app(CheckInUnit::class)($owner, $unit);
    expect($refusedUnknownDob->isRefused())->toBeTrue()
        ->and($refusedUnknownDob->refusal)->toBe('card_missing');

    // Once unknown-DOB adult signs, minor is excluded so check-in succeeds!
    signCardFor($ugUnknown, $owner);
    $ok = app(CheckInUnit::class)($owner, $unit);
    expect($ok->isRefused())->toBeFalse()
        ->and($unit->refresh()->status)->toBe(UnitStatus::CheckedIn);
});

test('unauthorized staff cannot bypass card requirement via payload while authorized staff can override, and refusal rolls back payment', function () {
    $this->travelTo('2026-10-15 14:00:00');

    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    app(OpenBusinessDate::class)($property, CarbonImmutable::parse('2026-10-15'));
    app(SeedRegistrationCardFields::class)($property);
    app(SeedRegistrationTerms::class)($property);

    $property->settings->update([
        'card_required_for_check_in' => true,
        'registration_card_scope' => RegistrationCardScope::PrimaryOnly,
    ]);

    $roomType = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->for($roomType)->create(['number' => '102']);
    $guest = Guest::factory()->for($property)->create(['nationality_code' => 'MY']);
    $reservation = Reservation::factory()->for($property)->create(['booker_guest_id' => $guest->id]);
    $unit = ReservationUnit::factory()->for($property)->for($reservation)->for($roomType)->create([
        'arrival_date' => '2026-10-15',
        'departure_date' => '2026-10-16',
    ]);
    UnitNight::factory()->for($unit)->create(['date' => '2026-10-15', 'room_id' => $room->id, 'base_amount' => '150.00', 'amount' => '150.00']);
    Folio::factory()->for($property)->for($reservation)->create();
    UnitGuest::factory()->for($unit)->for($guest)->create(['is_primary' => true]);

    $paymentMethod = PaymentMethod::query()->where('property_id', $property->id)->firstOrFail();

    // FrontDesk does NOT have front-desk.check-in-without-card: sending without_card=true must NOT bypass
    $this->actingAs($frontDesk)
        ->post(route('reservations.units.check-in', [$property, $reservation, $unit]), [
            'without_card' => true,
            'collect_now' => true,
            'payment_method_id' => $paymentMethod->id,
            'idempotency_key' => 'ci-attempt-1',
        ])
        ->assertSessionHasErrors();

    expect($unit->refresh()->status)->toBe(UnitStatus::Confirmed)
        ->and(Payment::query()->where('property_id', $property->id)->count())->toBe(0);

    // Owner DOES have front-desk.check-in-without-card: override succeeds
    $this->actingAs($owner)
        ->post(route('reservations.units.check-in', [$property, $reservation, $unit]), [
            'without_card' => true,
        ])
        ->assertSessionHasNoErrors();

    expect($unit->refresh()->status)->toBe(UnitStatus::CheckedIn);
});
