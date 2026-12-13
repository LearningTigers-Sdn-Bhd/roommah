<?php

declare(strict_types=1);

use App\Enums\Rates\PricingBasis;
use App\Enums\Reservations\BookingSourceType;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Folio\FolioLine;
use App\Models\Guests\Guest;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\Support\PropertyTestHelper;

function setupImportProperty(): array
{
    Carbon::setTestNow(CarbonImmutable::parse('2026-06-10 09:00:00', 'UTC'));
    $property = PropertyTestHelper::createProperty(live: true);
    BusinessDate::factory()->for($property)->create(['date' => '2026-06-10', 'status' => 'open']);

    $roomType = RoomType::factory()->for($property)->create([
        'name' => 'Deluxe',
        'max_adults' => 2,
        'max_children' => 1,
    ]);
    $room101 = Room::factory()->for($property)->for($roomType)->create(['number' => '101']);
    $room102 = Room::factory()->for($property)->for($roomType)->create(['number' => '102']);

    $plan = RatePlan::factory()->for($property)->create([
        'name' => 'BAR',
        'pricing_basis' => PricingBasis::PerRoom,
    ]);
    $plan->roomTypes()->attach($roomType->id);

    foreach (['2026-06-10', '2026-06-11', '2026-06-12', '2026-06-13'] as $date) {
        Rate::factory()->for($property)->for($plan)->for($roomType)->create([
            'date' => $date,
            'amount' => '200.00',
        ]);
    }

    $source = BookingSource::factory()->for($property)->create([
        'name' => 'Phone',
        'type' => BookingSourceType::Direct,
    ]);

    return compact('property', 'roomType', 'room101', 'room102', 'plan', 'source');
}

function makeCsvUpload(string $csv, string $filename = 'arrivals.csv'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($filename, $csv);
}

test('past stays require manual access and a reason, post on the open date and replay once', function (): void {
    $s = setupImportProperty();
    $property = $s['property'];
    BusinessDate::factory()->for($property)->closed()->create(['date' => '2026-06-09']);
    Rate::factory()->for($property)->for($s['plan'])->for($s['roomType'])->create(['date' => '2026-06-09', 'amount' => '200.00']);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $staff = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);
    setPermissionsTeamId($property->id);
    $staff->givePermissionTo(PermissionEnum::ReservationsManage->value, PermissionEnum::GuestsManage->value);
    $url = route('reservations.import.store', ['property' => $property]);
    $csv = "res_no,guest,room,room_type,arrival,departure,adults,children,total,source,status\n"
        ."H01,Guest One,101,Deluxe,2026-06-09,2026-06-11,1,0,400.00,Phone,in_house\n"
        ."H02,Guest Two,102,Deluxe,2026-06-09,2026-06-10,1,0,200.00,Phone,checked_out\n";
    $payload = fn () => ['file' => makeCsvUpload($csv), 'reason' => 'Recover missed stays'];
    $this->actingAs($staff)->postJson($url, $payload())->assertForbidden()->assertJsonPath('error_code', 'past_stay_forbidden');
    $this->actingAs($owner)->postJson($url, ['file' => makeCsvUpload($csv)])->assertUnprocessable()->assertJsonPath('error_code', 'past_stay_reason_required');
    $this->postJson($url, ['file' => makeCsvUpload(str_replace(',101,', ',,', $csv))])->assertUnprocessable()->assertJsonPath('error_code', 'import_has_problems');
    expect(Reservation::query()->where('property_id', $property->id)->count())->toBe(0);
    $this->postJson($url, $payload())->assertCreated();
    $this->postJson($url, $payload())->assertOk();
    $units = ReservationUnit::query()->where('property_id', $property->id)->orderBy('id')->get();
    expect($units)->toHaveCount(2)
        ->and($units[0]->status->value)->toBe('checked_in')
        ->and($units[1]->status->value)->toBe('checked_out');
    $lines = FolioLine::query()->where('property_id', $property->id)->whereDate('service_date', '2026-06-09')->get();
    expect($lines)->toHaveCount(2);
    foreach ($lines as $line) {
        expect($line->posting_date->toDateString())->toBe('2026-06-10');
    }
});

test('arrival import enforces permissions and property isolation', function (): void {
    $s = setupImportProperty();
    $otherProperty = PropertyTestHelper::createProperty(live: true);
    $viewer = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Housekeeping);
    $manager = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Manager);

    $csv = "res_no,guest,room,room_type,arrival,departure,adults,children,total,source,status\n"
        ."RES100,Jane Doe,101,Deluxe,2026-06-10,2026-06-12,2,0,420.00,Phone,confirmed\n";

    $this->actingAs($viewer)
        ->getJson(route('reservations.import', ['property' => $s['property']]))
        ->assertForbidden();

    $this->actingAs($viewer)
        ->postJson(route('reservations.import.preview', ['property' => $s['property']]), [
            'file' => makeCsvUpload($csv),
        ])
        ->assertForbidden();

    $this->actingAs($manager)
        ->getJson(route('reservations.import', ['property' => $otherProperty]))
        ->assertNotFound();

    $this->actingAs($manager)
        ->get(route('reservations.import.template', ['property' => $s['property']]))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');

    // Import creates guest records as well as reservations.
    $frontDesk = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Housekeeping);
    setPermissionsTeamId($s['property']->id);
    $frontDesk->givePermissionTo(PermissionEnum::ReservationsManage->value);

    $confirm = route('reservations.import.store', ['property' => $s['property']]);
    $this->actingAs($frontDesk)->postJson($confirm, ['file' => makeCsvUpload($csv)])->assertForbidden();

    setPermissionsTeamId($s['property']->id);
    $frontDesk->givePermissionTo(PermissionEnum::GuestsManage->value);
    $this->actingAs($frontDesk->fresh())
        ->postJson($confirm, ['file' => makeCsvUpload($csv)])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'price_override_not_allowed');

    expect(Reservation::query()->where('property_id', $s['property']->id)->count())->toBe(0);
});

test('arrival import rejects malformed, unsupported, empty, and oversized files', function (): void {
    $s = setupImportProperty();
    $manager = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Manager);

    $this->actingAs($manager)
        ->postJson(route('reservations.import.preview', ['property' => $s['property']]), [
            'file' => makeCsvUpload('not-a-csv', 'arrivals.xlsx'),
        ])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'unsupported_format');

    $this->actingAs($manager)
        ->postJson(route('reservations.import.preview', ['property' => $s['property']]), [
            'file' => makeCsvUpload("foo,bar\n1,2\n"),
        ])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'missing_headers');

    $this->actingAs($manager)
        ->postJson(route('reservations.import.preview', ['property' => $s['property']]), [
            'file' => makeCsvUpload("res_no,guest,arrival,departure,adults,total\n"),
        ])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'empty_file');

    $lines = ['res_no,guest,room_type,arrival,departure,adults,total,source'];

    for ($i = 1; $i <= 301; $i++) {
        $lines[] = "RES{$i},Guest {$i},Deluxe,2026-06-10,2026-06-11,1,200.00,Phone";
    }

    $this->actingAs($manager)
        ->postJson(route('reservations.import.preview', ['property' => $s['property']]), [
            'file' => makeCsvUpload(implode("\n", $lines)),
        ])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'too_many_rows');
});

test('arrival import groups related references, skips already-imported rows on retry, and supports eZee CSV', function (): void {
    $s = setupImportProperty();
    $manager = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Manager);

    $csv = "res_no,guest,room,room_type,arrival,departure,adults,children,total,source,status,notes\n"
        ."RES4840-1,Mr. Ali Bin Abu,101,Deluxe,2026-06-10,2026-06-12,2,0,450.00,Phone,confirmed,VIP\n"
        ."RES4840-2,Siti Aminah,102,Deluxe,2026-06-10,2026-06-12,2,0,430.00,Phone,confirmed,Near lift\n"
        ."RES9999,Cancelled Guest,101,Deluxe,2026-06-10,2026-06-12,1,0,200.00,Phone,cancelled,\n";

    $this->actingAs($manager)
        ->postJson(route('reservations.import.preview', ['property' => $s['property']]), [
            'file' => makeCsvUpload($csv),
        ])
        ->assertOk()
        ->assertJsonPath('preview.format', 'roommah_csv')
        ->assertJsonPath('preview.can_import', true)
        ->assertJsonPath('preview.importable_count', 2)
        ->assertJsonPath('preview.skipped_count', 1)
        ->assertJsonPath('preview.groups.0.group_no', 'RES4840')
        ->assertJsonPath('preview.groups.0.row_count', 2);

    $this->actingAs($manager)
        ->postJson(route('reservations.import.store', ['property' => $s['property']]), [
            'file' => makeCsvUpload($csv),
        ])
        ->assertCreated()
        ->assertJsonPath('result.created_count', 1)
        ->assertJsonPath('result.skipped_count', 1)
        ->assertJsonPath('result.already_imported_count', 0);

    $reservation = Reservation::query()->where('property_id', $s['property']->id)->with('units.nights')->firstOrFail();
    $assignedRoomIds = $reservation->units
        ->flatMap(static fn ($unit) => $unit->nights->pluck('room_id'))
        ->unique()
        ->sort()
        ->values()
        ->all();

    expect($reservation->external_reference)->toBe('RES4840')
        ->and($reservation->group_name)->toBe('Ali Bin Abu (RES4840)')
        ->and($reservation->units)->toHaveCount(2)
        ->and($assignedRoomIds)->toBe([$s['room101']->id, $s['room102']->id]);

    // Safe retry of the same file skips already-imported rows and creates zero duplicates.
    $this->actingAs($manager)
        ->postJson(route('reservations.import.store', ['property' => $s['property']]), [
            'file' => makeCsvUpload($csv),
        ])
        ->assertOk()
        ->assertJsonPath('result.created_count', 0)
        ->assertJsonPath('result.already_imported_count', 2);

    expect(Reservation::query()->where('property_id', $s['property']->id)->count())->toBe(1);

    // eZee CSV format preview works on a free date.
    $ezee = "Res. No.,Guest,Room,Arrival,Departure,Pax,Rate(RM),Nights,Deposit(RM),Business Source,Res.Type\n"
        ."200,Ms. Farah Lee,101 - Deluxe Room,12/06/2026 03:00:00 PM,14/06/2026 12:00:00 PM,2/1,130.00,2,0.00,Phone,Confirm Booking\n";

    $this->actingAs($manager)
        ->postJson(route('reservations.import.preview', ['property' => $s['property']]), [
            'file' => makeCsvUpload($ezee, 'ezee-arrivals.csv'),
        ])
        ->assertOk()
        ->assertJsonPath('preview.format', 'ezee_csv')
        ->assertJsonPath('preview.can_import', true)
        ->assertJsonPath('preview.rows.0.guest', 'Farah Lee')
        ->assertJsonPath('preview.rows.0.room', '101')
        ->assertJsonPath('preview.rows.0.adults', 2)
        ->assertJsonPath('preview.rows.0.children', 1)
        ->assertJsonPath('preview.rows.0.arrival_time', '15:00')
        ->assertJsonPath('preview.rows.0.total', '260.00');

    $this->postJson(route('reservations.import.store', ['property' => $s['property']]), [
        'file' => makeCsvUpload($ezee),
    ])->assertCreated();

    expect(Reservation::query()->where('property_id', $s['property']->id)->where('external_reference', '200')->exists())->toBeTrue();
});

test('arrival import flags duplicate references and explicitly blocks deferred or out-of-scope dependencies', function (): void {
    $s = setupImportProperty();
    $manager = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Manager);

    $dupCsv = "res_no,guest,room_type,arrival,departure,adults,total,source\n"
        ."RES1,Guest A,Deluxe,2026-06-10,2026-06-11,1,200.00,Phone\n"
        ."RES1,Guest B,Deluxe,2026-06-10,2026-06-11,1,200.00,Phone\n";

    $this->actingAs($manager)
        ->postJson(route('reservations.import.preview', ['property' => $s['property']]), [
            'file' => makeCsvUpload($dupCsv),
        ])
        ->assertOk()
        ->assertJsonPath('preview.can_import', false)
        ->assertJsonPath('preview.problem_count', 2);

    $depCsv = "res_no,guest,room,room_type,arrival,departure,adults,total,deposit,source,status,boat_in,notes\n"
        ."PAST1,Legacy Guest,101,Deluxe,2026-06-08,2026-06-11,1,600.00,,Phone,in_house,,\n"
        ."DEP1,Deposit Guest,102,Deluxe,2026-06-10,2026-06-11,1,200.00,50.00,Phone,confirmed,,\n"
        ."BOAT1,Boat Guest,,Deluxe,2026-06-11,2026-06-12,1,200.00,,Phone,confirmed,09:30,\n"
        ."CUT1,Cut Guest,,Deluxe,2026-06-11,2026-06-12,1,200.00,,Phone,confirmed,,Synced via Bukku\n";

    $preview = $this->actingAs($manager)
        ->postJson(route('reservations.import.preview', ['property' => $s['property']]), [
            'file' => makeCsvUpload($depCsv),
        ])
        ->assertOk()
        ->assertJsonPath('preview.can_import', false)
        ->assertJsonPath('preview.blocked_dependency_count', 4)
        ->json('preview');

    expect($preview['dependencies'])->toContain(
        'legacy_stay_ingestion',
        'deposit_posting',
        'transportation_boats',
        'out_of_scope_integration',
    );

    $this->actingAs($manager)
        ->postJson(route('reservations.import.store', ['property' => $s['property']]), [
            'file' => makeCsvUpload($depCsv),
        ])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'blocked_dependency');

    expect(Reservation::query()->where('property_id', $s['property']->id)->count())->toBe(0);
});

test('arrival import catches stale previews, sold-out inventory, and rolls back atomically on a refused row', function (): void {
    $s = setupImportProperty();
    $manager = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Manager);

    // 1. Stale preview & sold-out inventory on confirm: 2 rooms total; preview 2 rows (OK), then occupy 1 room before confirm.
    $twoRoomCsv = "res_no,guest,room,room_type,arrival,departure,adults,total,source\n"
        ."STALE1,Guest One,101,Deluxe,2026-06-10,2026-06-11,1,200.00,Phone\n"
        ."STALE2,Guest Two,102,Deluxe,2026-06-10,2026-06-11,1,200.00,Phone\n";

    $this->actingAs($manager)
        ->postJson(route('reservations.import.preview', ['property' => $s['property']]), [
            'file' => makeCsvUpload($twoRoomCsv),
        ])
        ->assertOk()
        ->assertJsonPath('preview.can_import', true);

    // Occupy room 102 after preview so inventory is now sold out for 2 rows.
    $singleCsv = "res_no,guest,room,room_type,arrival,departure,adults,total,source\n"
        ."FIRST,Early Booker,102,Deluxe,2026-06-10,2026-06-11,1,200.00,Phone\n";

    $this->actingAs($manager)
        ->postJson(route('reservations.import.store', ['property' => $s['property']]), [
            'file' => makeCsvUpload($singleCsv),
        ])
        ->assertCreated();

    $this->actingAs($manager)
        ->postJson(route('reservations.import.store', ['property' => $s['property']]), [
            'file' => makeCsvUpload($twoRoomCsv),
        ])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'import_has_problems');

    expect(Reservation::query()->where('property_id', $s['property']->id)->count())->toBe(1);

    // 2. Full atomic rollback when Group A succeeds in CreateBooking but Group B is refused (no rate on 2026-06-25).
    $rollbackCsv = "res_no,guest,room_type,arrival,departure,adults,total,source\n"
        ."OKGROUP,Good Guest,Deluxe,2026-06-11,2026-06-12,1,200.00,Phone\n"
        ."BADGROUP,No Rate Guest,Deluxe,2026-06-25,2026-06-26,1,200.00,Phone\n";

    $guestsBefore = Guest::query()->where('property_id', $s['property']->id)->count();

    $this->actingAs($manager)
        ->postJson(route('reservations.import.store', ['property' => $s['property']]), [
            'file' => makeCsvUpload($rollbackCsv),
        ])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'rate_missing');

    expect(Reservation::query()->where('property_id', $s['property']->id)->count())->toBe(1)
        ->and(Guest::query()->where('property_id', $s['property']->id)->count())->toBe($guestsBefore);
});

test('arrival import reports impossible dates and malformed people and money values before booking', function (): void {
    $s = setupImportProperty();
    $manager = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Manager);
    $csv = "res_no,guest,room_type,arrival,departure,adults,total,source\n"
        ."BADDATE,Guest A,Deluxe,2026-06-31,2026-07-03,1,200.00,Phone\n"
        ."BADPAX,Guest B,Deluxe,2026-06-10,2026-06-11,1abc,200.00,Phone\n"
        ."BADMONEY,Guest C,Deluxe,2026-06-10,2026-06-11,1,99999999999.00,Phone\n";

    $this->actingAs($manager)
        ->postJson(route('reservations.import.preview', ['property' => $s['property']]), ['file' => makeCsvUpload($csv)])
        ->assertOk()
        ->assertJsonPath('preview.can_import', false)
        ->assertJsonPath('preview.problem_count', 3);
});
