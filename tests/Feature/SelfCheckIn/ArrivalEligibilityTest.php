<?php

declare(strict_types=1);

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Registration\FieldVisibility;
use App\Enums\Registration\RegistrationCardField;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Features\SelfCheckIn;
use App\Models\Catalogues\Tax;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCardFieldSetting;
use App\Services\SelfCheckIn\ArrivalEligibility;
use Carbon\CarbonImmutable;
use Laravel\Pennant\Feature;
use Tests\Support\FrontDeskTestHelper;

function allowArrivalWithoutIdentityPhotos(Property $property): void
{
    RegistrationCardFieldSetting::query()->upsert([
        'property_id' => $property->id,
        'field' => RegistrationCardField::IdentityDocument->value,
        'visibility' => FieldVisibility::Optional->value,
        'position' => 0,
    ], ['property_id', 'field'], ['visibility']);
}

it('waits for the booked arrival time in the property time zone, not UTC', function (): void {
    $hotel = FrontDeskTestHelper::setupProperty();
    allowArrivalWithoutIdentityPhotos($hotel['property']);
    Feature::for($hotel['property'])->activate(SelfCheckIn::class);
    ['unit' => $unit] = FrontDeskTestHelper::createOvernightUnit(
        $hotel['property'], $hotel['roomType'], $hotel['ratePlan'], $hotel['source'], '2026-06-10', '2026-06-11',
    );
    $unit->update(['arrival_time' => '16:30']);
    $eligibility = app(ArrivalEligibility::class);

    $this->travelTo(CarbonImmutable::parse('2026-06-10 08:29:59 UTC'));
    expect($eligibility->refusal($unit->fresh()))->toBe('arrival_too_early');

    $this->travelTo(CarbonImmutable::parse('2026-06-10 08:30:00 UTC'));
    expect($eligibility->refusal($unit->fresh()))->toBeNull();
});

it('refuses arrival when the business date is not open', function (BusinessDateStatus $status): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 09:00:00 UTC'));
    $hotel = FrontDeskTestHelper::setupProperty();
    Feature::for($hotel['property'])->activate(SelfCheckIn::class);
    ['unit' => $unit] = FrontDeskTestHelper::createOvernightUnit(
        $hotel['property'], $hotel['roomType'], $hotel['ratePlan'], $hotel['source'], '2026-06-10', '2026-06-11',
    );
    $hotel['businessDate']->update(['status' => $status]);

    $eligibility = app(ArrivalEligibility::class);

    expect($eligibility->refusal($unit))->toBe('business_date_closed');
})->with([
    'closed' => BusinessDateStatus::Closed,
    'auditing' => BusinessDateStatus::Auditing,
]);

it('honors StayDay for a pending audit but refuses an overdue business date', function (string $businessDate, ?string $refusal): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 08:30:00 UTC'));
    $hotel = FrontDeskTestHelper::setupProperty($businessDate);
    allowArrivalWithoutIdentityPhotos($hotel['property']);
    Feature::for($hotel['property'])->activate(SelfCheckIn::class);
    ['unit' => $unit] = FrontDeskTestHelper::createOvernightUnit(
        $hotel['property'], $hotel['roomType'], $hotel['ratePlan'], $hotel['source'], '2026-06-10', '2026-06-11',
    );

    $eligibility = app(ArrivalEligibility::class);

    expect($eligibility->refusal($unit))->toBe($refusal);
})->with([
    'pending audit' => ['2026-06-09', null],
    'overdue audit' => ['2026-06-08', 'business_date_closed'],
]);

it('stops day-use arrival at the booked departure time', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 06:00:00 UTC'));
    $hotel = FrontDeskTestHelper::setupProperty();
    Feature::for($hotel['property'])->activate(SelfCheckIn::class);
    ['unit' => $unit] = FrontDeskTestHelper::createOvernightUnit(
        $hotel['property'], $hotel['roomType'], $hotel['ratePlan'], $hotel['source'], '2026-06-10', '2026-06-11',
    );
    $unit->forceFill([
        'stay_type' => StayType::DayUse,
        'departure_date' => '2026-06-10',
        'arrival_time' => '10:00',
        'departure_time' => '14:00',
    ])->save();

    $eligibility = app(ArrivalEligibility::class);

    expect($eligibility->refusal($unit))->toBe('arrival_too_late');
});

it('refuses PIN when the required identity photo is missing', function (): void {
    $hotel = FrontDeskTestHelper::setupProperty();
    ['unit' => $unit] = FrontDeskTestHelper::createOvernightUnit(
        $hotel['property'], $hotel['roomType'], $hotel['ratePlan'], $hotel['source'], '2026-06-10', '2026-06-11',
        status: UnitStatus::CheckedIn,
    );

    $eligibility = app(ArrivalEligibility::class);

    expect($eligibility->credentialsRefusal($unit))->toBe('identity_required');
});

it('does not let an empty required-card guest list satisfy the PIN credential check', function (): void {
    $hotel = FrontDeskTestHelper::setupProperty();
    allowArrivalWithoutIdentityPhotos($hotel['property']);
    $hotel['property']->settings()->update(['card_required_for_check_in' => true]);
    ['unit' => $unit] = FrontDeskTestHelper::createOvernightUnit(
        $hotel['property'], $hotel['roomType'], $hotel['ratePlan'], $hotel['source'], '2026-06-10', '2026-06-11',
        status: UnitStatus::CheckedIn,
    );
    $unit->guests()->update(['is_primary' => false]);

    $eligibility = app(ArrivalEligibility::class);

    expect($eligibility->credentialsRefusal($unit))->toBe('registration_card_required');
});

it('still requires nationality for PIN without reapplying the arrival window', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 02:00:00 UTC'));
    $hotel = FrontDeskTestHelper::setupProperty();
    allowArrivalWithoutIdentityPhotos($hotel['property']);
    Tax::query()->where('property_id', $hotel['property']->id)->where('foreign_guests_only', true)->update(['enabled' => true]);
    ['unit' => $unit] = FrontDeskTestHelper::createOvernightUnit(
        $hotel['property'], $hotel['roomType'], $hotel['ratePlan'], $hotel['source'], '2026-06-10', '2026-06-11',
        status: UnitStatus::CheckedIn,
        nationality: null,
    );

    $eligibility = app(ArrivalEligibility::class);

    expect($eligibility->credentialsRefusal($unit))->toBe('nationality_required');
});
