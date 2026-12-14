<?php

declare(strict_types=1);

use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\PostFolioCharge;
use App\Actions\Folio\PostingResult;
use App\Actions\Folio\PostMissedNights;
use App\Actions\Folio\PostRoomCharges;
use App\Actions\Folio\PostScheduledAddOns;
use App\Actions\FrontDesk\ExtendStay;
use App\Actions\FrontDesk\MarkNoShow;
use App\Actions\FrontDesk\PostUnitPolicyFee;
use App\Actions\FrontDesk\UnitStayResult;
use App\Actions\NightAudit\ClaimBusinessDate;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditTrigger;
use App\Enums\Reservations\UnitStatus;
use App\Exceptions\ActionRefused;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Reservations\UnitAddOn;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Folio\OpenBusinessDate;
use App\Services\NightAudit\AuditOwnership;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00:00', 'Asia/Kuala_Lumpur'));
});

test('only the claim owner can post a room and scheduled add-on during audit', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10');
    $property = $ctx['property'];
    $staff = PropertyTestHelper::addStaff($property);
    $date = $ctx['businessDate']->date;
    $owner = new AuditOwnership(app(ClaimBusinessDate::class)($property, $ctx['businessDate']->id, AuditTrigger::Manual, $staff));
    $unit = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', $ctx['room101'], status: UnitStatus::CheckedIn)['unit'];
    $extra = UnitAddOn::factory()->for($unit, 'reservationUnit')->create(['service_date' => '2026-06-10', 'unit_amount' => '25.00']);
    $tomorrow = UnitAddOn::factory()->for($unit, 'reservationUnit')->create(['service_date' => '2026-06-11']);
    $rooms = app(PostRoomCharges::class);
    $extras = app(PostScheduledAddOns::class);

    expect(DB::transaction(fn () => $owner->lockForProperty($property->id))->toDateString())->toBe('2026-06-10')
        ->and($rooms($staff, $unit, $date)->refusal)->toBe(PostingResult::REFUSAL_NO_BUSINESS_DATE)
        ->and($rooms(null, $unit, $date)->refusal)->toBe(PostingResult::REFUSAL_NO_BUSINESS_DATE)
        ->and($extras->post($staff, $property, $extra->id, $date)->refusal)->toBe(PostingResult::REFUSAL_NO_BUSINESS_DATE)
        ->and($extras->post(null, $property, $extra->id, $date->addDay(), $owner)->refusal)->toBe(PostingResult::REFUSAL_NO_BUSINESS_DATE)
        ->and($extras->post(null, $property, $tomorrow->id, $date, $owner)->refusal)->toBe(PostingResult::REFUSAL_SERVICE_DATE_INVALID)
        ->and(Folio::query()->where('property_id', $property->id)->exists())->toBeFalse();

    $room = $rooms(null, $unit, $date, audit: $owner);
    $posted = $extras->post(null, $property, $extra->id, $date, audit: $owner);

    expect($room->line()?->posting_date->toDateString())->toBe('2026-06-10')
        ->and($room->line()?->amount)->toBe('200.00')
        ->and($posted->line()?->posting_date->toDateString())->toBe('2026-06-10')
        ->and($posted->line()?->amount)->toBe('25.00')
        ->and($extra->refresh()->folio_line_id)->toBe($posted->line()?->id)
        ->and($rooms(null, $unit, $date, audit: $owner)->replayed)->toBeTrue()
        ->and($extras->post(null, $property, $extra->id, $date, audit: $owner)->replayed)->toBeTrue();
});

test('extension carries audit ownership into missed nights and add-ons without backdating ledger entries', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10');
    $property = $ctx['property'];
    $staff = PropertyTestHelper::addStaff($property);
    BusinessDate::factory()->for($property)->closed()->create(['date' => '2026-06-09']);
    $owner = new AuditOwnership(app(ClaimBusinessDate::class)($property, $ctx['businessDate']->id, AuditTrigger::Manual, $staff));
    $unit = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-09', '2026-06-10', $ctx['room101'], status: UnitStatus::CheckedIn)['unit'];
    $extra = UnitAddOn::factory()->for($unit, 'reservationUnit')->create(['service_date' => '2026-06-09']);
    $departure = CarbonImmutable::parse('2026-06-11');
    $extend = app(ExtendStay::class);

    expect(app(PostMissedNights::class)($staff, $unit)->refusal)->toBe(PostingResult::REFUSAL_NO_BUSINESS_DATE)
        ->and($extend($staff, $unit, $departure)->refusal)->toBe(UnitStayResult::REFUSAL_NO_BUSINESS_DATE)
        ->and($unit->refresh()->departure_date->toDateString())->toBe('2026-06-10')
        ->and($extra->refresh()->folio_line_id)->toBeNull();

    $result = $extend(null, $unit, $departure, audit: $owner);
    $lines = FolioLine::query()->where('property_id', $property->id)->whereNull('parent_line_id')->orderBy('id')->get();

    expect($result->unit?->departure_date->toDateString())->toBe('2026-06-11')
        ->and($lines->pluck('idempotency_key')->all())->toBe(['night:'.$unit->nights()->whereDate('date', '2026-06-09')->sole()->id, 'addon:'.$extra->id])
        ->and($lines->map(fn (FolioLine $line): string => $line->service_date->toDateString())->all())->toBe(['2026-06-09', '2026-06-09'])
        ->and($lines->map(fn (FolioLine $line): string => $line->posting_date->toDateString())->all())->toBe(['2026-06-10', '2026-06-10']);
});

test('no-show and direct policy fees require an exact writable date before releasing a room or creating a folio', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10');
    $property = $ctx['property'];
    $staff = PropertyTestHelper::addStaff($property);
    $unit = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', $ctx['room101'])['unit'];
    $policy = RoomRevenuePolicy::query()->where('property_id', $property->id)->where('code', SystemTransactionCode::NoShowRevenue->value)->sole();
    $policy->update(['charge_mode' => PolicyChargeMode::FixedAmount, 'amount' => '40.00']);
    $fee = app(PostUnitPolicyFee::class);
    $amount = Money::of('40.00', 'MYR');
    $mark = app(MarkNoShow::class);

    expect($fee($staff, $unit, $policy, $amount, 'No-show', 'no_show', '2026-06-09')->refusal)->toBe(PostingResult::REFUSAL_NO_BUSINESS_DATE);
    $owner = new AuditOwnership(app(ClaimBusinessDate::class)($property, $ctx['businessDate']->id, AuditTrigger::Manual, $staff));

    expect($mark($staff, $unit)->refusal)->toBe(UnitStayResult::REFUSAL_NO_BUSINESS_DATE)
        ->and($fee($staff, $unit, $policy, $amount, 'No-show', 'no_show', '2026-06-10')->refusal)->toBe(PostingResult::REFUSAL_NO_BUSINESS_DATE)
        ->and($fee(null, $unit, $policy, $amount, 'No-show', 'no_show', '2026-06-11', $owner)->refusal)->toBe(PostingResult::REFUSAL_NO_BUSINESS_DATE)
        ->and($unit->refresh()->status)->toBe(UnitStatus::Confirmed)
        ->and($unit->nights()->sole()->room_id)->toBe($ctx['room101']->id)
        ->and(Folio::query()->where('property_id', $property->id)->exists())->toBeFalse();

    expect($mark(null, $unit, audit: $owner)->fee)->toBe('40.00')
        ->and($unit->refresh()->status)->toBe(UnitStatus::NoShow)
        ->and($unit->nights()->sole()->room_id)->toBeNull();
    $this->assertDatabaseHas('folio_lines', ['property_id' => $property->id, 'posting_date' => '2026-06-10', 'idempotency_key' => 'no_show:'.$unit->id.':1', 'amount' => '40.00']);
});

test('a stale audit capability never falls back to a later open date or another property', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10');
    $property = $ctx['property'];
    $date = $ctx['businessDate'];
    $staff = PropertyTestHelper::addStaff($property);
    $audit = app(ClaimBusinessDate::class)($property, $date->id, AuditTrigger::Manual, $staff);
    $owner = new AuditOwnership($audit);
    $other = FrontDeskTestHelper::setupProperty('2026-06-10');
    $lock = fn (int $id) => DB::transaction(fn () => app(OpenBusinessDate::class)->lockForProperty($id, $owner));

    expect(fn () => $lock($other['property']->id))->toThrow(ActionRefused::class);
    $audit->forceFill(['status' => AuditStatus::Failed])->save();
    expect(fn () => $lock($property->id))->toThrow(ActionRefused::class);
    $resumed = app(ClaimBusinessDate::class)($property, $date->id, AuditTrigger::Manual, $staff, resumeAttempt: $audit->attempt);
    expect(fn () => $lock($property->id))->toThrow(ActionRefused::class);

    $newOwner = new AuditOwnership($resumed);
    $date->update(['status' => BusinessDateStatus::Closed, 'closed_at' => now()]);
    BusinessDate::factory()->for($property)->create(['date' => '2026-06-11']);
    $unit = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', $ctx['room101'], status: UnitStatus::CheckedIn)['unit'];
    $post = app(PostRoomCharges::class);

    expect($post(null, $unit, $date->date, audit: $newOwner)->refusal)->toBe('stale_audit')
        ->and(FolioLine::query()->where('property_id', $property->id)->exists())->toBeFalse();
});

test('the guard checks both the running attempt and its secret token', function (string $field): void {
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10');
    $property = $ctx['property'];
    $audit = app(ClaimBusinessDate::class)($property, $ctx['businessDate']->id, AuditTrigger::Manual, PropertyTestHelper::addStaff($property));
    $owner = new AuditOwnership($audit);
    $audit->forceFill([$field => $field === 'attempt' ? 2 : (string) Str::uuid()])->save();

    expect(fn () => DB::transaction(fn () => $owner->lockForProperty($property->id)))->toThrow(ActionRefused::class);
})->with(['attempt', 'owner_token']);

test('the charge writer refuses direct postings on auditing and closed dates', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10');
    $property = $ctx['property'];
    $stay = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12', $ctx['room101'], status: UnitStatus::CheckedIn);
    $folio = app(CreateFolio::class)($stay['reservation'], $stay['unit']);
    $code = TransactionCode::query()->where('property_id', $property->id)->where('system_key', SystemTransactionCode::RoomRevenue->value)->sole();
    $amount = Money::of('100.00', 'MYR');
    $tax = app(TaxCalculator::class)->calculate($property, $code, $amount, '1', 'MY');
    $post = fn () => app(PostFolioCharge::class)(null, $folio, $code, 'Room', 1, $amount, $tax, 'guard:room', '2026-06-10');
    app(ClaimBusinessDate::class)($property, $ctx['businessDate']->id, AuditTrigger::Manual, PropertyTestHelper::addStaff($property));

    expect($post)->toThrow(ActionRefused::class);
    $ctx['businessDate']->update(['status' => BusinessDateStatus::Closed, 'closed_at' => now()]);
    BusinessDate::factory()->for($property)->create(['date' => '2026-06-11']);
    expect($post)->toThrow(ActionRefused::class)
        ->and(FolioLine::query()->where('property_id', $property->id)->exists())->toBeFalse();
});
