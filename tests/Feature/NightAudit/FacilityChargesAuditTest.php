<?php

declare(strict_types=1);

use App\Actions\Facilities\PostFacilityBooking;
use App\Actions\NightAudit\DismissAuditException;
use App\Actions\NightAudit\RunNightAudit;
use App\Enums\Facilities\FacilityBookingStatus;
use App\Enums\NightAudit\AuditCheck;
use App\Enums\NightAudit\AuditExceptionType;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditStep;
use App\Enums\NightAudit\AuditTrigger;
use App\Enums\Reservations\UnitStatus;
use App\Features\Facilities;
use App\Models\Events\Event;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\NightAudit\NightAuditException;
use App\Services\NightAudit\AuditReadiness;
use App\Services\NightAudit\ReadinessFacilities;
use Carbon\CarbonImmutable;
use Laravel\Pennant\Feature;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

/**
 * @return array<string, mixed>
 */
function facilityAuditWorld(bool $featureOn = true): array
{
    $ctx = FrontDeskTestHelper::setupProperty();
    if ($featureOn) {
        Feature::for($ctx['property'])->activate(Facilities::class);
    }
    $stay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-09', '2026-06-12', $ctx['room101'], status: UnitStatus::CheckedIn);
    $hall = Facility::factory()->for($ctx['property'])->create();
    $folio = Folio::factory()->create(['property_id' => $ctx['property']->id, 'reservation_id' => $stay['reservation']->id]);
    $book = fn (string $date, FacilityBookingStatus $status = FacilityBookingStatus::Confirmed): FacilityBooking => FacilityBooking::factory()->create([
        'property_id' => $ctx['property']->id, 'reservation_id' => $stay['reservation']->id, 'facility_id' => $hall->id,
        'folio_id' => $folio->id, 'booking_date' => $date, 'status' => $status,
        'cancelled_at' => $status === FacilityBookingStatus::Cancelled ? now() : null,
    ]);

    return [...$ctx, ...$stay, 'book' => $book, 'staff' => PropertyTestHelper::addStaff($ctx['property'])];
}

function runFacilityAudit(array $world): void
{
    test()->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    $audit = app(RunNightAudit::class)($world['property'], $world['businessDate']->id, AuditTrigger::Manual, $world['staff']);
    expect($audit->status)->toBe(AuditStatus::Completed);
}

test('the night audit posts confirmed bookings up to the business date once and leaves later ones', function (): void {
    $world = facilityAuditWorld();
    $today = ($world['book'])('2026-06-10');
    $missed = ($world['book'])('2026-06-08');
    $later = ($world['book'])('2026-06-11');
    $cancelled = ($world['book'])('2026-06-10', FacilityBookingStatus::Cancelled);

    runFacilityAudit($world);

    $line = fn (FacilityBooking $booking) => FolioLine::query()->where('property_id', $world['property']->id)->where('idempotency_key', 'facility:'.$booking->id)->whereNull('parent_line_id');
    expect($line($today)->sole()->posting_date->toDateString())->toBe('2026-06-10')
        ->and($line($missed)->sole()->service_date->toDateString())->toBe('2026-06-08')
        ->and($line($later)->exists())->toBeFalse()
        ->and($line($cancelled)->exists())->toBeFalse()
        ->and(NightAuditException::query()->where('type', AuditExceptionType::Facility->value)->exists())->toBeFalse();

    app(PostFacilityBooking::class)($world['staff'], $today);
    expect($line($today)->count())->toBe(1);
});

test('a tentative booking becomes a facility exception that posting it later resolves', function (): void {
    $world = facilityAuditWorld();
    $tentative = ($world['book'])('2026-06-10', FacilityBookingStatus::Tentative);

    runFacilityAudit($world);

    $exception = NightAuditException::query()->where('property_id', $world['property']->id)->sole();
    expect($exception->type)->toBe(AuditExceptionType::Facility)
        ->and($exception->step)->toBe(AuditStep::PostFacilityCharges)
        ->and($exception->facility_booking_id)->toBe($tentative->id)
        ->and($exception->reservation_unit_id)->toBeNull()
        ->and($exception->message)->toBe('facility_booking_tentative')
        ->and(FolioLine::query()->where('idempotency_key', 'facility:'.$tentative->id)->exists())->toBeFalse();

    $groups = app(AuditReadiness::class)->groups($world['property'], $world['property']->businessDates()->current()->sole(), $world['staff']);
    $carried = collect($groups)->firstWhere('check', AuditCheck::CarriedException);
    expect($carried?->reservation_id)->toBe($world['reservation']->id)
        ->and($carried->entries[0]->facility_booking_id)->toBe($tentative->id);

    $tentative->update(['status' => FacilityBookingStatus::Confirmed]);
    app(PostFacilityBooking::class)($world['staff'], $tentative);

    expect($exception->fresh()->resolved_at)->not->toBeNull()
        ->and($exception->fresh()->resolved_by)->toBe($world['staff']->id);
});

test('the night audit posts no facility charge while Facilities is off', function (): void {
    $world = facilityAuditWorld(featureOn: false);
    $booking = ($world['book'])('2026-06-10');

    runFacilityAudit($world);

    expect(FolioLine::query()->where('idempotency_key', 'facility:'.$booking->id)->exists())->toBeFalse()
        ->and(NightAuditException::query()->where('property_id', $world['property']->id)->exists())->toBeFalse();
});

test('a failed event booking charge is listed apart and can be dismissed', function (): void {
    $world = facilityAuditWorld();
    $event = Event::factory()->create(['property_id' => $world['property']->id]);
    $booking = ($world['book'])('2026-06-10', FacilityBookingStatus::Tentative);
    $booking->forceFill(['reservation_id' => null, 'event_id' => $event->id, 'folio_id' => $event->folio()->sole()->id])->save();
    runFacilityAudit($world);

    $events = app(ReadinessFacilities::class)->events($world['property'], CarbonImmutable::parse('2026-06-11'));
    app(DismissAuditException::class)($world['property'], $world['staff'], $events[0]['exception_id'], 'Handled by hand');

    expect($events)->toHaveCount(1)->and($events[0]['event_id'])->toBe($event->id)
        ->and(app(ReadinessFacilities::class)->events($world['property'], CarbonImmutable::parse('2026-06-11')))->toBe([]);
});
