<?php

declare(strict_types=1);

use App\Enums\Companies\CompanyStatus;
use App\Enums\Folio\FolioStatus;
use App\Enums\Payments\PaymentStatus;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\UnitStatus;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Folio\FolioRoutingRule;
use App\Models\Guests\Guest;
use App\Models\Payments\Payment;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\MarketSegment;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\ReservationUnitChild;
use App\Models\Reservations\ReservationUnitTaxWaiver;
use App\Models\Reservations\UnitAddOn;
use App\Models\Reservations\UnitDayUse;
use App\Models\Reservations\UnitGuest;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function expectDbConstraintFailure(Closure $write): void
{
    expect(static fn () => DB::transaction($write))->toThrow(QueryException::class);
}

test('factories create valid stay and ledger records and status enums enforce transitions', function (): void {
    $company = Company::factory()->create();
    $segment = MarketSegment::factory()->create(['property_id' => $company->property_id]);
    $source = BookingSource::factory()->create(['property_id' => $company->property_id]);
    $reservation = Reservation::factory()->create([
        'property_id' => $company->property_id,
        'company_id' => $company->id,
        'booking_source_id' => $source->id,
        'market_segment_id' => $segment->id,
    ]);
    $unit = ReservationUnit::factory()->create([
        'reservation_id' => $reservation->id,
        'property_id' => $company->property_id,
    ]);
    $child = ReservationUnitChild::factory()->create(['reservation_unit_id' => $unit->id, 'age' => 6]);
    $night = UnitNight::factory()->create(['reservation_unit_id' => $unit->id]);
    $occupant = UnitGuest::factory()->primary()->create(['reservation_unit_id' => $unit->id]);
    $addOn = UnitAddOn::factory()->create(['reservation_unit_id' => $unit->id]);
    $waiver = ReservationUnitTaxWaiver::factory()->create(['reservation_unit_id' => $unit->id]);
    $folio = Folio::factory()->forUnit($unit)->create();
    $line = FolioLine::factory()->create(['folio_id' => $folio->id, 'property_id' => $company->property_id]);
    $rule = FolioRoutingRule::factory()->create([
        'reservation_id' => $reservation->id,
        'target_folio_id' => $folio->id,
    ]);
    $payment = Payment::factory()->create(['folio_id' => $folio->id, 'property_id' => $company->property_id]);

    expect($child->age)->toBe(6)
        ->and($night->amount)->toBe('200.00')
        ->and($occupant->is_primary)->toBeTrue()
        ->and($addOn->quantity)->toBe(1)
        ->and($waiver->paid_to)->toBe('Booking.com')
        ->and($line->posting_group)->toBeString()
        ->and($rule->target_folio_id)->toBe($folio->id)
        ->and($payment->amount)->toBe('100.00');

    expect(UnitStatus::Confirmed->canTransitionTo(UnitStatus::CheckedIn))->toBeTrue()
        ->and(UnitStatus::Confirmed->canTransitionTo(UnitStatus::CheckedOut))->toBeFalse()
        ->and(UnitStatus::CheckedIn->canTransitionTo(UnitStatus::CheckedOut))->toBeTrue()
        ->and(UnitStatus::CheckedOut->canTransitionTo(UnitStatus::Confirmed))->toBeFalse()
        ->and(UnitStatus::Cancelled->canTransitionTo(UnitStatus::Confirmed))->toBeTrue()
        ->and(UnitStatus::NoShow->canTransitionTo(UnitStatus::Confirmed))->toBeTrue();

    expect(ReservationStatus::fromUnits([UnitStatus::Cancelled]))->toBe(ReservationStatus::Cancelled)
        ->and(ReservationStatus::fromUnits([UnitStatus::NoShow, UnitStatus::Cancelled]))->toBe(ReservationStatus::Completed)
        ->and(ReservationStatus::fromUnits([UnitStatus::CheckedIn, UnitStatus::Confirmed]))->toBe(ReservationStatus::InHouse)
        ->and(ReservationStatus::fromUnits([UnitStatus::CheckedOut, UnitStatus::Cancelled]))->toBe(ReservationStatus::Completed)
        ->and(ReservationStatus::fromUnits([UnitStatus::CheckedOut, UnitStatus::Confirmed]))->toBe(ReservationStatus::Confirmed);

    expect(FolioStatus::Open->canTransitionTo(FolioStatus::Closed))->toBeTrue()
        ->and(FolioStatus::Closed->canTransitionTo(FolioStatus::Open))->toBeTrue()
        ->and(FolioStatus::Voided->canTransitionTo(FolioStatus::Open))->toBeFalse()
        ->and(CompanyStatus::Active->canTransitionTo(CompanyStatus::Suspended))->toBeTrue()
        ->and(PaymentStatus::Pending->canTransitionTo(PaymentStatus::Completed))->toBeTrue()
        ->and(PaymentStatus::Completed->canTransitionTo(PaymentStatus::Failed))->toBeFalse();
});

test('database refuses duplicate room and bed nights, allows separate beds, and releases on clear', function (): void {
    $property = Property::factory()->create();
    $roomType = RoomType::factory()->create(['property_id' => $property->id]);
    $room = Room::factory()->create(['property_id' => $property->id, 'room_type_id' => $roomType->id]);

    $dormType = RoomType::factory()->bed()->create(['property_id' => $property->id]);
    $dorm = Room::factory()->create(['property_id' => $property->id, 'room_type_id' => $dormType->id]);
    $bedA = Bed::factory()->create(['room_id' => $dorm->id, 'label' => 'A1']);
    $bedB = Bed::factory()->create(['room_id' => $dorm->id, 'label' => 'A2']);

    $ratePlan = RatePlan::factory()->create(['property_id' => $property->id]);
    $unit1 = ReservationUnit::factory()->create(['property_id' => $property->id, 'room_type_id' => $roomType->id, 'rate_plan_id' => $ratePlan->id]);
    $unit2 = ReservationUnit::factory()->create(['property_id' => $property->id, 'room_type_id' => $roomType->id, 'rate_plan_id' => $ratePlan->id]);

    // First room night succeeds.
    $nightId = DB::table('unit_nights')->insertGetId([
        'reservation_unit_id' => $unit1->id,
        'date' => '2026-12-15',
        'rate_plan_id' => $ratePlan->id,
        'room_id' => $room->id,
        'bed_id' => null,
        'base_amount' => '150.00',
        'extra_amount' => '0.00',
        'supplement_amount' => '0.00',
        'discount_amount' => '0.00',
        'amount' => '150.00',
    ]);

    // Duplicate room night via direct DB write fails.
    expectDbConstraintFailure(fn () => DB::table('unit_nights')->insert([
        'reservation_unit_id' => $unit2->id,
        'date' => '2026-12-15',
        'rate_plan_id' => $ratePlan->id,
        'room_id' => $room->id,
        'bed_id' => null,
        'base_amount' => '150.00',
        'extra_amount' => '0.00',
        'supplement_amount' => '0.00',
        'discount_amount' => '0.00',
        'amount' => '150.00',
    ]));

    // Clearing room_id (as cancel/no-show does) releases the room for unit2.
    DB::table('unit_nights')->where('id', $nightId)->update(['room_id' => null]);
    DB::table('unit_nights')->insert([
        'reservation_unit_id' => $unit2->id,
        'date' => '2026-12-15',
        'rate_plan_id' => $ratePlan->id,
        'room_id' => $room->id,
        'bed_id' => null,
        'base_amount' => '150.00',
        'extra_amount' => '0.00',
        'supplement_amount' => '0.00',
        'discount_amount' => '0.00',
        'amount' => '150.00',
    ]);

    // Separate beds in the same dorm on the same night succeed.
    $bedUnit1 = ReservationUnit::factory()->create(['property_id' => $property->id, 'room_type_id' => $dormType->id, 'rate_plan_id' => $ratePlan->id]);
    $bedUnit2 = ReservationUnit::factory()->create(['property_id' => $property->id, 'room_type_id' => $dormType->id, 'rate_plan_id' => $ratePlan->id]);
    $bedUnit3 = ReservationUnit::factory()->create(['property_id' => $property->id, 'room_type_id' => $dormType->id, 'rate_plan_id' => $ratePlan->id]);

    UnitNight::factory()->create(['reservation_unit_id' => $bedUnit1->id, 'date' => '2026-12-16', 'bed_id' => $bedA->id]);
    UnitNight::factory()->create(['reservation_unit_id' => $bedUnit2->id, 'date' => '2026-12-16', 'bed_id' => $bedB->id]);

    // Duplicate bed night fails.
    expectDbConstraintFailure(fn () => DB::table('unit_nights')->insert([
        'reservation_unit_id' => $bedUnit3->id,
        'date' => '2026-12-16',
        'rate_plan_id' => $ratePlan->id,
        'room_id' => null,
        'bed_id' => $bedA->id,
        'base_amount' => '50.00',
        'extra_amount' => '0.00',
        'supplement_amount' => '0.00',
        'discount_amount' => '0.00',
        'amount' => '50.00',
    ]));

    // Assigning the dorm as a whole room on the same date fails while a bed is assigned.
    expectDbConstraintFailure(fn () => DB::table('unit_nights')->insert([
        'reservation_unit_id' => $bedUnit3->id,
        'date' => '2026-12-16',
        'rate_plan_id' => $ratePlan->id,
        'room_id' => $dorm->id,
        'bed_id' => null,
        'base_amount' => '200.00',
        'extra_amount' => '0.00',
        'supplement_amount' => '0.00',
        'discount_amount' => '0.00',
        'amount' => '200.00',
    ]));
});

test('database enforces day use exclusion, enum CHECK constraints, immutability, and property-scoped idempotency', function (): void {
    $propertyA = Property::factory()->create();
    $propertyB = Property::factory()->create();

    $roomTypeA = RoomType::factory()->create(['property_id' => $propertyA->id]);
    $roomA = Room::factory()->create(['property_id' => $propertyA->id, 'room_type_id' => $roomTypeA->id]);
    $dayUnit1 = ReservationUnit::factory()->dayUse('2026-12-20')->create(['property_id' => $propertyA->id, 'room_type_id' => $roomTypeA->id]);
    $dayUnit2 = ReservationUnit::factory()->dayUse('2026-12-20')->create(['property_id' => $propertyA->id, 'room_type_id' => $roomTypeA->id]);

    UnitDayUse::factory()->create([
        'reservation_unit_id' => $dayUnit1->id,
        'date' => '2026-12-20',
        'room_id' => $roomA->id,
        'starts_at' => '10:00:00',
        'ends_at' => '14:00:00',
        'hours' => 4,
    ]);

    // Overlapping day use on the same room is refused by GiST exclusion constraint.
    expectDbConstraintFailure(fn () => UnitDayUse::factory()->create([
        'reservation_unit_id' => $dayUnit2->id,
        'date' => '2026-12-20',
        'room_id' => $roomA->id,
        'starts_at' => '13:00:00',
        'ends_at' => '16:00:00',
        'hours' => 3,
    ]));

    // Adjacent slot starting at 14:00 succeeds.
    UnitDayUse::factory()->create([
        'reservation_unit_id' => $dayUnit2->id,
        'date' => '2026-12-20',
        'room_id' => $roomA->id,
        'starts_at' => '14:00:00',
        'ends_at' => '17:00:00',
        'hours' => 3,
    ]);

    // Invalid statuses fail CHECK constraints.
    expectDbConstraintFailure(fn () => DB::table('reservation_units')->where('id', $dayUnit1->id)->update(['status' => 'bogus']));

    $folioA = Folio::factory()->create(['property_id' => $propertyA->id]);
    $folioB = Folio::factory()->create(['property_id' => $propertyB->id]);

    expectDbConstraintFailure(fn () => DB::table('folios')->where('id', $folioA->id)->update(['status' => 'bogus']));

    // Same idempotency key is allowed across different properties, refused within the same property.
    $lineA = FolioLine::factory()->create([
        'folio_id' => $folioA->id,
        'property_id' => $propertyA->id,
        'idempotency_key' => 'shared-key:1',
    ]);
    $lineB = FolioLine::factory()->create([
        'folio_id' => $folioB->id,
        'property_id' => $propertyB->id,
        'idempotency_key' => 'shared-key:1',
    ]);
    expect($lineB->id)->not->toBe($lineA->id);

    expectDbConstraintFailure(fn () => FolioLine::factory()->create([
        'folio_id' => $folioA->id,
        'property_id' => $propertyA->id,
        'idempotency_key' => 'shared-key:1',
    ]));

    // service_date > posting_date is refused.
    expectDbConstraintFailure(fn () => FolioLine::factory()->create([
        'folio_id' => $folioA->id,
        'property_id' => $propertyA->id,
        'posting_date' => '2026-12-12',
        'service_date' => '2026-12-13',
    ]));

    // Append-only triggers refuse direct UPDATE and DELETE on folio_lines and payments.
    expectDbConstraintFailure(fn () => DB::table('folio_lines')->where('id', $lineA->id)->update(['description' => 'Tampered']));
    expectDbConstraintFailure(fn () => DB::table('folio_lines')->where('id', $lineA->id)->delete());

    $paymentA = Payment::factory()->create(['folio_id' => $folioA->id, 'property_id' => $propertyA->id]);
    expectDbConstraintFailure(fn () => DB::table('payments')->where('id', $paymentA->id)->update(['amount' => '1.00']));
    expectDbConstraintFailure(fn () => DB::table('payments')->where('id', $paymentA->id)->delete());

    // Routing rule NULLS NOT DISTINCT refuses duplicate selectors with nulls.
    FolioRoutingRule::factory()->create([
        'reservation_id' => $folioA->reservation_id,
        'reservation_unit_id' => null,
        'category' => null,
        'transaction_code_id' => null,
        'target_folio_id' => $folioA->id,
    ]);
    expectDbConstraintFailure(fn () => FolioRoutingRule::factory()->create([
        'reservation_id' => $folioA->reservation_id,
        'reservation_unit_id' => null,
        'category' => null,
        'transaction_code_id' => null,
        'target_folio_id' => $folioA->id,
    ]));
});

test('database refuses foreign-property references on direct writes across stay and ledger tables', function (): void {
    $propertyA = Property::factory()->create();
    $propertyB = Property::factory()->create();

    $guestB = Guest::factory()->create(['property_id' => $propertyB->id]);
    $companyB = Company::factory()->create(['property_id' => $propertyB->id]);
    $roomTypeB = RoomType::factory()->create(['property_id' => $propertyB->id]);
    $roomB = Room::factory()->create(['property_id' => $propertyB->id, 'room_type_id' => $roomTypeB->id]);
    $ratePlanB = RatePlan::factory()->create(['property_id' => $propertyB->id]);
    $chargeItemB = ChargeItem::factory()->create(['property_id' => $propertyB->id]);
    $taxB = Tax::factory()->create(['property_id' => $propertyB->id]);
    $codeB = TransactionCode::factory()->create(['property_id' => $propertyB->id]);
    $methodB = PaymentMethod::factory()->create(['property_id' => $propertyB->id]);

    $reservationA = Reservation::factory()->create(['property_id' => $propertyA->id]);
    $unitA = ReservationUnit::factory()->create(['reservation_id' => $reservationA->id, 'property_id' => $propertyA->id]);
    $folioA = Folio::factory()->create(['reservation_id' => $reservationA->id, 'property_id' => $propertyA->id]);
    $folioB = Folio::factory()->create(['property_id' => $propertyB->id]);

    // Reservation referencing Property B guest or company.
    expectDbConstraintFailure(fn () => Reservation::factory()->create(['property_id' => $propertyA->id, 'booker_guest_id' => $guestB->id]));
    expectDbConstraintFailure(fn () => Reservation::factory()->create(['property_id' => $propertyA->id, 'company_id' => $companyB->id]));

    // ReservationUnit referencing Property B room type or rate plan.
    expectDbConstraintFailure(fn () => ReservationUnit::factory()->create(['reservation_id' => $reservationA->id, 'property_id' => $propertyA->id, 'room_type_id' => $roomTypeB->id]));
    expectDbConstraintFailure(fn () => ReservationUnit::factory()->create(['reservation_id' => $reservationA->id, 'property_id' => $propertyA->id, 'rate_plan_id' => $ratePlanB->id]));

    // UnitNight, UnitGuest, UnitAddOn, UnitDayUse, TaxWaiver referencing Property B records.
    expectDbConstraintFailure(fn () => UnitNight::factory()->create(['reservation_unit_id' => $unitA->id, 'room_id' => $roomB->id]));
    expectDbConstraintFailure(fn () => UnitGuest::factory()->create(['reservation_unit_id' => $unitA->id, 'guest_id' => $guestB->id]));
    expectDbConstraintFailure(fn () => UnitAddOn::factory()->create(['reservation_unit_id' => $unitA->id, 'charge_item_id' => $chargeItemB->id]));
    expectDbConstraintFailure(fn () => UnitDayUse::factory()->create(['reservation_unit_id' => $unitA->id, 'room_id' => $roomB->id]));
    expectDbConstraintFailure(fn () => ReservationUnitTaxWaiver::factory()->create(['reservation_unit_id' => $unitA->id, 'property_id' => $propertyA->id, 'tax_id' => $taxB->id]));

    // Folio, FolioLine, FolioRoutingRule, Payment referencing Property B records.
    expectDbConstraintFailure(fn () => Folio::factory()->create(['reservation_id' => $reservationA->id, 'property_id' => $propertyA->id, 'payer_guest_id' => $guestB->id]));
    expectDbConstraintFailure(fn () => FolioLine::factory()->create(['folio_id' => $folioB->id, 'property_id' => $propertyA->id, 'posting_group' => (string) Str::uuid()]));
    expectDbConstraintFailure(fn () => FolioLine::factory()->create(['folio_id' => $folioA->id, 'property_id' => $propertyA->id, 'transaction_code_id' => $codeB->id]));
    expectDbConstraintFailure(fn () => FolioRoutingRule::factory()->create(['reservation_id' => $reservationA->id, 'target_folio_id' => $folioB->id]));
    expectDbConstraintFailure(fn () => FolioRoutingRule::factory()->create(['reservation_id' => $reservationA->id, 'target_folio_id' => $folioA->id, 'transaction_code_id' => $codeB->id]));
    expectDbConstraintFailure(fn () => Payment::factory()->create(['folio_id' => $folioA->id, 'property_id' => $propertyA->id, 'payment_method_id' => $methodB->id]));
});
