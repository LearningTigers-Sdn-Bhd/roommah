<?php

declare(strict_types=1);

use App\Actions\Guests\AnonymizeGuest;
use App\Actions\Guests\MergeGuests;
use App\Enums\Folio\FolioStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitGuest;
use App\Models\User;

test('AnonymizeGuest refuses checked-in occupants and guests with open balances, while allowing controls', function (): void {
    $actor = User::factory()->create();
    $property = Property::factory()->create();
    $otherProperty = Property::factory()->create();
    $anonymize = app(AnonymizeGuest::class);

    // 1. Checked-in occupant is refused.
    $inHouseGuest = Guest::factory()->create(['property_id' => $property->id]);
    $checkedInUnit = ReservationUnit::factory()->checkedIn()->create(['property_id' => $property->id]);
    UnitGuest::factory()->primary()->create([
        'reservation_unit_id' => $checkedInUnit->id,
        'guest_id' => $inHouseGuest->id,
    ]);
    expect($anonymize($actor, $inHouseGuest))->toBeFalse()
        ->and($inHouseGuest->fresh()->anonymized_at)->toBeNull();

    // Control: a booker who is NOT an occupant of a checked-in unit may be anonymized.
    $bookerOnly = Guest::factory()->create(['property_id' => $property->id]);
    $bookerRes = Reservation::factory()->create([
        'property_id' => $property->id,
        'booker_guest_id' => $bookerOnly->id,
    ]);
    ReservationUnit::factory()->checkedIn()->create([
        'property_id' => $property->id,
        'reservation_id' => $bookerRes->id,
    ]);
    expect($anonymize($actor, $bookerOnly))->toBeTrue()
        ->and($bookerOnly->fresh()->anonymized_at)->not->toBeNull();

    // 2. Guest paying a folio with an open non-zero balance is refused.
    $owingGuest = Guest::factory()->create(['property_id' => $property->id]);
    $openFolio = Folio::factory()->create([
        'property_id' => $property->id,
        'payer_guest_id' => $owingGuest->id,
    ]);
    FolioLine::factory()->create([
        'property_id' => $property->id,
        'folio_id' => $openFolio->id,
        'amount' => '150.00',
    ]);
    expect($anonymize($actor, $owingGuest))->toBeFalse()
        ->and($owingGuest->fresh()->anonymized_at)->toBeNull();

    // Control: once settled to 0.00, the guest can be anonymized.
    FolioLine::factory()->create([
        'property_id' => $property->id,
        'folio_id' => $openFolio->id,
        'amount' => '-150.00',
    ]);
    expect($anonymize($actor, $owingGuest))->toBeTrue()
        ->and($owingGuest->fresh()->anonymized_at)->not->toBeNull();

    // Control: voided folio with non-zero lines does not block anonymization.
    $voidedGuest = Guest::factory()->create(['property_id' => $property->id]);
    $voidedFolio = Folio::factory()->create([
        'property_id' => $property->id,
        'payer_guest_id' => $voidedGuest->id,
        'status' => FolioStatus::Voided,
    ]);
    FolioLine::factory()->create([
        'property_id' => $property->id,
        'folio_id' => $voidedFolio->id,
        'amount' => '50.00',
    ]);
    expect($anonymize($actor, $voidedGuest))->toBeTrue();

    // Control: open balance in another property does not affect a guest in this property.
    $cleanGuest = Guest::factory()->create(['property_id' => $property->id]);
    $otherGuest = Guest::factory()->create(['property_id' => $otherProperty->id]);
    $otherFolio = Folio::factory()->create([
        'property_id' => $otherProperty->id,
        'payer_guest_id' => $otherGuest->id,
    ]);
    FolioLine::factory()->create([
        'property_id' => $otherProperty->id,
        'folio_id' => $otherFolio->id,
        'amount' => '200.00',
    ]);
    expect($anonymize($actor, $cleanGuest))->toBeTrue();
});

test('MergeGuests repoints reservations, unit guests with deduplication, and folios to the survivor', function (): void {
    $actor = User::factory()->create();
    $property = Property::factory()->create();
    $survivor = Guest::factory()->create(['property_id' => $property->id]);
    $merged = Guest::factory()->create(['property_id' => $property->id]);

    $reservation = Reservation::factory()->create([
        'property_id' => $property->id,
        'booker_guest_id' => $merged->id,
    ]);
    $sharedUnit = ReservationUnit::factory()->create([
        'property_id' => $property->id,
        'reservation_id' => $reservation->id,
    ]);
    $otherUnit = ReservationUnit::factory()->create([
        'property_id' => $property->id,
        'reservation_id' => $reservation->id,
    ]);

    // Both guests occupy sharedUnit, with merged guest as primary.
    UnitGuest::factory()->create(['reservation_unit_id' => $sharedUnit->id, 'guest_id' => $survivor->id, 'is_primary' => false]);
    UnitGuest::factory()->primary()->create(['reservation_unit_id' => $sharedUnit->id, 'guest_id' => $merged->id]);
    UnitGuest::factory()->create(['reservation_unit_id' => $otherUnit->id, 'guest_id' => $merged->id]);

    $folio = Folio::factory()->forUnit($sharedUnit)->create(['payer_guest_id' => $merged->id]);

    expect(app(MergeGuests::class)($actor, $survivor, $merged))->toBeTrue();

    expect($reservation->fresh()->booker_guest_id)->toBe($survivor->id)
        ->and($folio->fresh()->payer_guest_id)->toBe($survivor->id)
        ->and(UnitGuest::query()->where('reservation_unit_id', $sharedUnit->id)->count())->toBe(1)
        ->and(UnitGuest::query()->where('reservation_unit_id', $sharedUnit->id)->where('guest_id', $survivor->id)->value('is_primary'))->toBeTrue()
        ->and(UnitGuest::query()->where('reservation_unit_id', $otherUnit->id)->value('guest_id'))->toBe($survivor->id);
});
