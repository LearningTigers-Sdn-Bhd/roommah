<?php

declare(strict_types=1);

use App\Actions\BusinessDates\OpenBusinessDate;
use App\Actions\GuestRequests\AssignGuestRequest;
use App\Actions\GuestRequests\CancelGuestRequest;
use App\Actions\GuestRequests\OpenGuestRequest;
use App\Actions\GuestRequests\ReopenGuestRequest;
use App\Actions\GuestRequests\ResolveGuestRequest;
use App\Actions\GuestRequests\StartGuestRequest;
use App\Enums\GuestRequests\GuestRequestRefusal;
use App\Enums\GuestRequests\GuestRequestSource;
use App\Enums\GuestRequests\GuestRequestStatus;
use App\Enums\GuestRequests\GuestRequestType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\GuestRequests\GuestRequest;
use App\Models\Guests\Guest;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitGuest;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Notifications\GuestRequests\GuestRequestAssignedNotification;
use App\Services\FrontDesk\Dashboard\DashboardTodo;
use App\Services\GuestRequests\GuestRequestMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

test('open guest request validates target, room-stay matching, foreign property, and stay status eligibility', function () {
    $this->travelTo('2026-10-15 14:00:00');

    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);
    $ownerA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);
    app(OpenBusinessDate::class)($propertyA, CarbonImmutable::parse('2026-10-15'));

    $roomTypeA = RoomType::factory()->for($propertyA)->create();
    $room101 = Room::factory()->for($propertyA)->for($roomTypeA)->create(['number' => '101']);
    $room102 = Room::factory()->for($propertyA)->for($roomTypeA)->create(['number' => '102']);
    $roomForeign = Room::factory()->for($propertyB)->for(RoomType::factory()->for($propertyB))->create(['number' => '999']);

    $guest = Guest::factory()->for($propertyA)->create(['full_name' => 'Guest One']);
    $reservation = Reservation::factory()->for($propertyA)->create(['booker_guest_id' => $guest->id]);

    $inHouseUnit = ReservationUnit::factory()->for($propertyA)->for($reservation)->for($roomTypeA)->create([
        'status' => UnitStatus::CheckedIn,
        'arrival_date' => '2026-10-15',
        'departure_date' => '2026-10-17',
        'checked_in_at' => '2026-10-15 12:00:00',
    ]);
    UnitNight::factory()->for($inHouseUnit)->create(['date' => '2026-10-15', 'room_id' => $room101->id, 'base_amount' => '150.00', 'amount' => '150.00']);
    UnitGuest::factory()->for($inHouseUnit)->for($guest)->create(['is_primary' => true]);

    $checkedOutUnit = ReservationUnit::factory()->for($propertyA)->for($reservation)->for($roomTypeA)->create([
        'status' => UnitStatus::CheckedOut,
        'arrival_date' => '2026-10-13',
        'departure_date' => '2026-10-15',
        'checked_in_at' => '2026-10-13 15:00:00',
        'checked_out_at' => '2026-10-15 11:00:00',
    ]);
    UnitNight::factory()->for($checkedOutUnit)->create(['date' => '2026-10-14', 'room_id' => $room102->id, 'base_amount' => '150.00', 'amount' => '150.00']);

    $open = app(OpenGuestRequest::class);

    // Missing both room and stay refused
    expect($open($ownerA, $propertyA, GuestRequestType::Housekeeping, GuestRequestSource::InPerson, 'Towels', null, null)->refusal)
        ->toBe(GuestRequestRefusal::NoTarget);

    // Foreign room refused
    expect($open($ownerA, $propertyA, GuestRequestType::Housekeeping, GuestRequestSource::InPerson, 'Towels', null, $roomForeign->id)->refusal)
        ->toBe(GuestRequestRefusal::NoTarget);

    // Mismatched room and stay refused
    expect($open($ownerA, $propertyA, GuestRequestType::Housekeeping, GuestRequestSource::InPerson, 'Towels', $inHouseUnit, $room102->id)->refusal)
        ->toBe(GuestRequestRefusal::RoomMismatch);

    // Stay-only request auto-fills room from today's night
    $stayOnly = $open($ownerA, $propertyA, GuestRequestType::Housekeeping, GuestRequestSource::Phone, 'Extra pillows', $inHouseUnit, null);
    expect($stayOnly->isRefused())->toBeFalse()
        ->and($stayOnly->request?->room_id)->toBe($room101->id);

    // Room-only request succeeds for Maintenance
    $roomOnly = $open($ownerA, $propertyA, GuestRequestType::Maintenance, GuestRequestSource::InPerson, 'AC dripping', null, $room101->id);
    expect($roomOnly->isRefused())->toBeFalse()
        ->and($roomOnly->request?->reservation_unit_id)->toBeNull();

    // Checked-out stay refused for Housekeeping/Maintenance, allowed for Complaint & Other
    expect($open($ownerA, $propertyA, GuestRequestType::Housekeeping, GuestRequestSource::Phone, 'Clean', $checkedOutUnit, null)->refusal)
        ->toBe(GuestRequestRefusal::StayNotInHouse);
    expect($open($ownerA, $propertyA, GuestRequestType::Maintenance, GuestRequestSource::Phone, 'Fix', $checkedOutUnit, null)->refusal)
        ->toBe(GuestRequestRefusal::StayNotInHouse);
    expect($open($ownerA, $propertyA, GuestRequestType::Complaint, GuestRequestSource::Message, 'Noise last night', $checkedOutUnit, null)->isRefused())
        ->toBeFalse();
    expect($open($ownerA, $propertyA, GuestRequestType::Other, GuestRequestSource::Phone, 'Lost charger', $checkedOutUnit, null)->isRefused())
        ->toBeFalse();
});

test('lifecycle transitions, idempotency, closed-date reopen refusal, and post-commit notifications work correctly', function () {
    Notification::fake();
    $this->travelTo('2026-10-15 23:00:00');

    $property = PropertyTestHelper::createProperty(live: true);
    $otherProperty = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $housekeeper = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);
    $foreignStaff = PropertyTestHelper::addStaff($otherProperty, DefaultRoleEnum::Housekeeping);
    $inactiveStaff = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping, User::factory()->create(['deactivated_at' => now()]));
    app(OpenBusinessDate::class)($property, CarbonImmutable::parse('2026-10-15'));

    $room = Room::factory()->for($property)->for(RoomType::factory()->for($property))->create(['number' => '201']);
    $req = app(OpenGuestRequest::class)($owner, $property, GuestRequestType::Complaint, GuestRequestSource::InPerson, 'No hot water', null, $room->id)->request;
    assert($req instanceof GuestRequest);

    // Invalid assignees refused
    expect(app(AssignGuestRequest::class)($owner, $req, $foreignStaff->id)->refusal)->toBe(GuestRequestRefusal::AssigneeNotAllowed);
    expect(app(AssignGuestRequest::class)($owner, $req, $inactiveStaff->id)->refusal)->toBe(GuestRequestRefusal::AssigneeNotAllowed);

    // Rolled-back assignment sends NO notification
    try {
        DB::transaction(function () use ($owner, $req, $housekeeper): void {
            app(AssignGuestRequest::class)($owner, $req, $housekeeper->id);

            throw new RuntimeException('Simulated rollback');
        });
    } catch (RuntimeException) {
    }
    Notification::assertNothingSent();

    // Committed assignment sends notification once; duplicate assign does not re-notify
    expect(app(AssignGuestRequest::class)($owner, $req, $housekeeper->id)->isRefused())->toBeFalse();
    Notification::assertSentToTimes($housekeeper, GuestRequestAssignedNotification::class, 1);

    expect(app(AssignGuestRequest::class)($owner, $req, $housekeeper->id)->isRefused())->toBeFalse();
    Notification::assertSentToTimes($housekeeper, GuestRequestAssignedNotification::class, 1);

    // Start -> duplicate start idempotent -> InProgress cannot be reopened via ReopenGuestRequest
    expect(app(StartGuestRequest::class)($housekeeper, $req)->request?->status)->toBe(GuestRequestStatus::InProgress);
    expect(app(StartGuestRequest::class)($housekeeper, $req)->request?->status)->toBe(GuestRequestStatus::InProgress);
    expect(app(ReopenGuestRequest::class)($owner, $req)->refusal)->toBe(GuestRequestRefusal::InvalidTransition);

    // Overnight resolve at 08:00 next morning while business date 2026-10-15 is still open
    $this->travel(9)->hours();
    $resolved = app(ResolveGuestRequest::class)($housekeeper, $req, 'Reset heater')->request;
    expect($resolved?->status)->toBe(GuestRequestStatus::Resolved)
        ->and($resolved?->resolved_business_date?->toDateString())->toBe('2026-10-15')
        ->and($resolved?->elapsedSeconds())->toBe(9 * 3600);

    $this->travelTo('2026-10-15 11:00:00');
    DB::table('business_dates')->where('property_id', $property->id)->update(['status' => 'closed']);
    expect(app(ReopenGuestRequest::class)($owner, $req)->refusal)->toBe(GuestRequestRefusal::ResolvedOnClosedDate);
    DB::table('business_dates')->where('property_id', $property->id)->update(['status' => 'open']);

    $this->travelTo('2026-10-16 08:00:00');
    // Same-business-date reopen succeeds and preserves original opened_at
    $originalOpenedAt = $req->opened_at->toIso8601String();
    $reopened = app(ReopenGuestRequest::class)($owner, $req)->request;
    expect($reopened?->status)->toBe(GuestRequestStatus::Open)
        ->and($reopened?->opened_at->toIso8601String())->toBe($originalOpenedAt);

    // Re-resolve 1 hour later -> duration measured from FIRST opened_at to FINAL resolved_at (10 hours)
    $this->travel(1)->hour();
    $finalResolved = app(ResolveGuestRequest::class)($housekeeper, $req, 'Replaced valve')->request;
    expect($finalResolved?->elapsedSeconds())->toBe(10 * 3600);

    // Advance open business date to 2026-10-16 -> reopening a request resolved on closed date 2026-10-15 is refused!
    DB::table('business_dates')->where('property_id', $property->id)->update(['status' => 'closed']);
    DB::table('business_dates')->insert([
        'property_id' => $property->id,
        'date' => '2026-10-16',
        'status' => 'open',
        'opened_at' => now(),
    ]);

    expect(app(ReopenGuestRequest::class)($owner, $req)->refusal)->toBe(GuestRequestRefusal::ResolvedOnClosedDate);

    // Cancel requires note, and cancelled request CAN reopen across dates
    $req2 = app(OpenGuestRequest::class)($owner, $property, GuestRequestType::Other, GuestRequestSource::Phone, 'Taxi', null, $room->id)->request;
    assert($req2 instanceof GuestRequest);
    expect(app(CancelGuestRequest::class)($owner, $req2, '   ')->refusal)->toBe(GuestRequestRefusal::NoteRequired);
    expect(app(CancelGuestRequest::class)($owner, $req2, 'Guest changed mind')->request?->status)->toBe(GuestRequestStatus::Cancelled);
    expect(app(ReopenGuestRequest::class)($owner, $req2)->request?->status)->toBe(GuestRequestStatus::Open);
});

test('metrics compute median elapsed clock seconds excluding cancelled requests and staying stable by resolved business date', function () {
    $this->travelTo('2026-10-15 10:00:00');

    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    app(OpenBusinessDate::class)($property, CarbonImmutable::parse('2026-10-15'));

    $room = Room::factory()->for($property)->for(RoomType::factory()->for($property))->create(['number' => '301']);
    $open = app(OpenGuestRequest::class);
    $resolve = app(ResolveGuestRequest::class);
    $cancel = app(CancelGuestRequest::class);

    // Empty period returns null median, never 0
    $empty = app(GuestRequestMetrics::class)->forPeriod($property, CarbonImmutable::parse('2026-10-15'), CarbonImmutable::parse('2026-10-15'));
    expect($empty['complaint']['median_seconds'])->toBeNull()
        ->and($empty['complaint']['resolved_count'])->toBe(0);

    // Three complaints resolved in 600s, 1800s, 7200s -> median = 1800s
    $c1 = $open($owner, $property, GuestRequestType::Complaint, GuestRequestSource::InPerson, 'C1', null, $room->id)->request;
    $c2 = $open($owner, $property, GuestRequestType::Complaint, GuestRequestSource::InPerson, 'C2', null, $room->id)->request;
    $c3 = $open($owner, $property, GuestRequestType::Complaint, GuestRequestSource::InPerson, 'C3', null, $room->id)->request;
    $cCancelled = $open($owner, $property, GuestRequestType::Complaint, GuestRequestSource::InPerson, 'C4', null, $room->id)->request;
    $cOpen = $open($owner, $property, GuestRequestType::Complaint, GuestRequestSource::InPerson, 'C5', null, $room->id)->request;
    assert($c1 && $c2 && $c3 && $cCancelled && $cOpen);

    $this->travel(10)->minutes(); // 600s
    $resolve($owner, $c1, 'Done');
    $cancel($owner, $cCancelled, 'Duplicate');

    $this->travel(20)->minutes(); // 1800s total
    $resolve($owner, $c2, 'Done');

    $this->travel(90)->minutes(); // 7200s total
    $resolve($owner, $c3, 'Done');

    $metrics = app(GuestRequestMetrics::class)->forPeriod($property, CarbonImmutable::parse('2026-10-15'), CarbonImmutable::parse('2026-10-15'));
    expect($metrics['complaint']['median_seconds'])->toBe(1800)
        ->and($metrics['complaint']['resolved_count'])->toBe(3)
        ->and($metrics['complaint']['open_count'])->toBe(1)
        ->and($metrics['complaint']['oldest_open_at'])->toBe($cOpen->opened_at->toIso8601String());
});

test('routes enforce permissions, property isolation, malformed IDs, privacy for housekeeping, reservation listing, and fixed query counts', function () {
    $this->travelTo('2026-10-15 10:00:00');

    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);
    $ownerA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);
    $housekeeperA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Housekeeping);
    $financeA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Finance);
    app(OpenBusinessDate::class)($propertyA, CarbonImmutable::parse('2026-10-15'));

    $roomTypeA = RoomType::factory()->for($propertyA)->create();
    $roomA = Room::factory()->for($propertyA)->for($roomTypeA)->create(['number' => '401']);
    $roomB = Room::factory()->for($propertyB)->for(RoomType::factory()->for($propertyB))->create(['number' => '501']);

    $guest = Guest::factory()->for($propertyA)->create([
        'full_name' => 'Privacy Guest',
        'phone' => '+60171112222',
        'email' => 'secret-req@example.test',
    ]);
    $reservation = Reservation::factory()->for($propertyA)->create(['booker_guest_id' => $guest->id]);
    $unit = ReservationUnit::factory()->for($propertyA)->for($reservation)->for($roomTypeA)->create([
        'status' => UnitStatus::CheckedIn,
        'arrival_date' => '2026-10-15',
        'departure_date' => '2026-10-16',
        'checked_in_at' => '2026-10-15 09:00:00',
    ]);
    UnitNight::factory()->for($unit)->create(['date' => '2026-10-15', 'room_id' => $roomA->id, 'base_amount' => '299.00', 'amount' => '299.00']);
    UnitGuest::factory()->for($unit)->for($guest)->create(['is_primary' => true]);

    $reqA = app(OpenGuestRequest::class)($ownerA, $propertyA, GuestRequestType::Housekeeping, GuestRequestSource::InPerson, 'Need iron', $unit, null)->request;
    $reqB = app(OpenGuestRequest::class)(null, $propertyB, GuestRequestType::Housekeeping, GuestRequestSource::InPerson, 'Other prop', null, $roomB->id)->request;
    assert($reqA && $reqB);

    setPermissionsTeamId($propertyA->id);
    $todo = app(DashboardTodo::class);
    $day = CarbonImmutable::parse('2026-10-15');
    $summary = collect($todo->forDate($propertyA, $day, $ownerA)['items'])->firstWhere('kind', 'guest_requests');
    expect($summary['active_count'])->toBe(1)
        ->and($summary['oldest_opened_at'])->toBe($reqA->opened_at->toIso8601String())
        ->and(collect($todo->forDate($propertyA, $day, $financeA)['items'])->firstWhere('kind', 'guest_requests'))->toBeNull();

    // Finance cannot view; Housekeeper can view & resolve but cannot create/cancel
    $this->actingAs($financeA)->get(route('guest-requests.index', $propertyA))->assertForbidden();
    $this->actingAs($housekeeperA)->postJson(route('guest-requests.store', $propertyA), [
        'type' => GuestRequestType::Housekeeping->value,
        'source' => GuestRequestSource::InPerson->value,
        'details' => 'Towels',
        'room_id' => $roomA->id,
    ])->assertForbidden();

    $this->actingAs($ownerA)->getJson(route('guest-requests.metrics', [
        'property' => $propertyA, 'from' => '2026-99-98', 'to' => ['bad'],
    ]))->assertUnprocessable()->assertJsonValidationErrors(['from', 'to']);

    // Foreign property & malformed IDs return 404
    $this->actingAs($ownerA)->getJson(route('guest-requests.show', [$propertyA, $reqB]))->assertNotFound();
    $this->actingAs($ownerA)->getJson("/p/{$propertyA->code}/guest-requests/abc")->assertNotFound();
    $this->actingAs($ownerA)->getJson("/p/{$propertyA->code}/guest-requests/99999999999999999999")->assertNotFound();

    // Reservation guest requests endpoint works
    $this->actingAs($ownerA)
        ->getJson(route('reservations.guest-requests.index', [$propertyA, $reservation]))
        ->assertOk()
        ->assertJsonCount(1, 'requests');

    // Housekeeping privacy check on index props (no guest phone/email/rates)
    $response = $this->actingAs($housekeeperA)
        ->get(route('guest-requests.index', $propertyA))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('guest-requests/index')
            ->where('counts.open', 1)
            ->has('requests', 1));

    $serialized = json_encode($response->inertiaProps('requests'));
    expect((string) $serialized)
        ->not->toContain('+60171112222')
        ->not->toContain('Privacy Guest')
        ->not->toContain('secret-req@example.test')
        ->not->toContain('299.00');

    // Fixed query count for list with 1 vs 11 requests
    // A returning user: the one-off write that remembers a newly opened property is not part of the page.
    $ownerA->forceFill(['last_property_id' => $propertyA->id])->save();

    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->actingAs($ownerA)->get(route('guest-requests.index', $propertyA))->assertOk();
    $queriesSmall = count(DB::getQueryLog());

    for ($i = 1; $i <= 10; $i++) {
        app(OpenGuestRequest::class)($ownerA, $propertyA, GuestRequestType::Housekeeping, GuestRequestSource::Phone, "Req {$i}", null, $roomA->id);
    }

    DB::flushQueryLog();
    $this->actingAs($ownerA)->get(route('guest-requests.index', $propertyA))->assertOk();
    $queriesLarge = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queriesLarge)->toBe($queriesSmall);
});
