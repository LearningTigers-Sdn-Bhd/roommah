<?php

declare(strict_types=1);

use App\Actions\Folio\PostRoomCharges;
use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\RefundPayment;
use App\Data\Payments\NewPaymentData;
use App\Enums\Folio\FolioStatus;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Payments\PaymentStatus;
use App\Enums\Registration\FieldVisibility;
use App\Enums\Registration\RegistrationCardField;
use App\Enums\Reservations\UnitStatus;
use App\Models\Catalogues\Tax;
use App\Models\Folio\Folio;
use App\Models\Payments\Payment;
use App\Models\Registration\RegistrationCardFieldSetting;
use App\Models\Reservations\ReservationUnit;
use App\Services\SelfCheckIn\ArrivalEligibility;
use App\Services\SelfCheckIn\SelfCheckInPayment;
use Carbon\CarbonImmutable;
use Tests\Support\FrontDeskTestHelper;

it('uses net deposits only for the deposit and non-deposit funds for the rest of check-in collection', function (): void {
    $date = CarbonImmutable::parse('2026-06-10', 'UTC');
    $this->travelTo($date->setTime(8, 30));
    $hotel = FrontDeskTestHelper::setupProperty(deposit: '100.00');
    RegistrationCardFieldSetting::query()->upsert([
        'property_id' => $hotel['property']->id,
        'field' => RegistrationCardField::IdentityDocument->value,
        'visibility' => FieldVisibility::Optional->value,
        'position' => 0,
    ], ['property_id', 'field'], ['visibility']);
    Tax::query()->where('property_id', $hotel['property']->id)->where('foreign_guests_only', true)
        ->update(['enabled' => true, 'collect_at_check_in' => true, 'rate' => '10.00']);
    ['reservation' => $reservation, 'unit' => $unit] = FrontDeskTestHelper::createOvernightUnit(
        $hotel['property'], $hotel['roomType'], $hotel['ratePlan'], $hotel['source'], '2026-06-10', '2026-06-12', $hotel['room101'],
        status: UnitStatus::CheckedIn, nationality: 'SG',
    );
    $record = app(RecordPayment::class);
    $refund = app(RefundPayment::class);
    $payment = app(SelfCheckInPayment::class);
    $cash = $hotel['cashMethod']->id;

    $partial = $record(null, $reservation, null, $unit, new NewPaymentData($cash, PaymentPurpose::SecurityDeposit, '40.19', null, 'partial'));
    expect($partial->refusal)->toBeNull();
    expect($payment->shortfall($unit))->toBe('79.81');

    $fullyHeld = $record(null, $reservation, null, $unit, new NewPaymentData($cash, PaymentPurpose::SecurityDeposit, '64.81', null, 'top-up'));
    expect($fullyHeld->refusal)->toBeNull();
    expect($payment->shortfall($unit))->toBe('20.00');

    // The first night's tax is now posted; the second is still scheduled. Neither can disappear or count twice.
    expect(app(PostRoomCharges::class)(null, $unit, $date)->refusal)->toBeNull();
    expect($payment->shortfall($unit))->toBe('20.00');

    $advance = $record(null, $reservation, null, $unit, new NewPaymentData($cash, PaymentPurpose::Advance, '20.00', null, 'advance'));
    expect($advance->refusal)->toBeNull();
    expect($payment->shortfall($unit))->toBe('0.00');

    expect($refund(null, $partial->payment, '12.34', null, 'deposit-refund')->refusal)->toBeNull();
    expect($payment->shortfall($unit))->toBe('7.34');
    expect(app(ArrivalEligibility::class)->credentialsRefusal($unit))->toBe('payment_required');

    expect($refund(null, $advance->payment, '3.21', null, 'advance-refund')->refusal)->toBeNull();
    expect($payment->shortfall($unit))->toBe('10.55');
});

it('ignores funds from other or voided folios and any incomplete payment', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 08:30:00 UTC'));
    $hotel = FrontDeskTestHelper::setupProperty(deposit: '100.00');
    ['reservation' => $reservation, 'unit' => $unit] = FrontDeskTestHelper::createOvernightUnit(
        $hotel['property'], $hotel['roomType'], $hotel['ratePlan'], $hotel['source'], '2026-06-10', '2026-06-11',
    );
    $other = ReservationUnit::factory()->for($hotel['property'])->for($reservation)->create([
        'room_type_id' => $unit->room_type_id,
        'rate_plan_id' => $unit->rate_plan_id,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-11',
    ]);
    $master = Folio::factory()->for($reservation)->for($hotel['property'])->create();
    $unitFolio = Folio::factory()->forUnit($unit)->create();
    $voidedFolio = Folio::factory()->forUnit($unit)->create(['status' => FolioStatus::Voided]);
    Payment::factory()->for($voidedFolio)->create();
    Payment::factory()->for($unitFolio)->create(['status' => PaymentStatus::Pending]);
    Payment::factory()->for($unitFolio)->create(['status' => PaymentStatus::Failed]);
    $record = app(RecordPayment::class);
    $cash = $hotel['cashMethod']->id;

    expect($record(null, $reservation, $master, null, new NewPaymentData($cash, PaymentPurpose::Advance, '100.00', null, 'master'))->refusal)->toBeNull();
    expect($record(null, $reservation, null, $other, new NewPaymentData($cash, PaymentPurpose::Advance, '100.00', null, 'other'))->refusal)->toBeNull();

    expect(app(SelfCheckInPayment::class)->shortfall($unit))->toBe('100.00');
});
