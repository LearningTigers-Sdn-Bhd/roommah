<?php

declare(strict_types=1);

use App\Actions\SelfCheckIn\IssueStayLink;
use App\Actions\SelfCheckIn\RevokeStayAccess;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Features\SelfCheckIn;
use App\Features\WalkInBooking;
use App\Models\Folio\Folio;
use App\Models\Payments\Payment;
use App\Models\Reservations\ReservationUnit;
use App\Models\SelfCheckIn\BookingPreCheckInToken;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 07:00:00 UTC'));
    Http::preventStrayRequests();
    Notification::fake();
    $hotel = FrontDeskTestHelper::setupProperty();
    $this->property = $hotel['property'];
    ['reservation' => $this->reservation, 'unit' => $this->unit, 'guest' => $guest] = FrontDeskTestHelper::createOvernightUnit(
        $this->property, $hotel['roomType'], $hotel['ratePlan'], $hotel['source'],
        '2026-06-10', '2026-06-12', $hotel['room101'],
    );
    $guest->update(['email' => 'trusted.booker@example.test']);
    $this->access = route('self-check-in.access', $this->property);
    $this->stay = route('self-check-in.stay', $this->property);
    Feature::for($this->property)->activate(SelfCheckIn::class);
});

it('exposes only public property information and requires a verified grant for the stay', function (): void {
    $entry = $this->get(route('self-check-in.entry', $this->property))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('self-check-in/entry')
            ->where('property.code', $this->property->code)->where('property.name', $this->property->name)->missing('stay')
            ->where('walkIn', false)->where('countries', [])->where('aiAssistant', false)
            ->missing('auth')->missing('currentProperty')->etc());
    $this->get($this->stay)->assertNotFound()->assertSee('Stay access unavailable')->assertDontSee($this->property->name);
    Feature::for($this->property)->activate(WalkInBooking::class);
    $this->get(route('self-check-in.entry', $this->property))->assertInertia(fn (Assert $page) => $page
        ->where('walkIn', true)->has('countries.0.label')->where('currencyDecimals', 2)->has('propertyTimeZone'));
    expect($entry->headers->get('Cache-Control'))->toContain('no-store');
    $entry->assertHeader('Referrer-Policy', 'no-referrer');
    $this->getJson($this->stay)->assertNotFound()->assertHeader('Referrer-Policy', 'no-referrer');
    $this->getJson($this->stay.'/'.$this->unit->id)->assertNotFound();
    $this->postJson($this->access, ['stay_id' => $this->unit->id])->assertNotFound();
});

it('requires the short code and independent email already on file, not name or staff reference', function (): void {
    foreach ([
        ['name' => 'Aisha Rahman'],
        ['short_code' => $this->reservation->short_code],
        ['short_code' => $this->reservation->short_code, 'email' => 'wrong@example.test'],
        ['short_code' => $this->reservation->reference, 'email' => 'trusted.booker@example.test'],
        ['short_code' => [$this->reservation->short_code], 'email' => ['trusted.booker@example.test']],
    ] as $body) {
        $this->postJson($this->access, $body)->assertNotFound()->assertJsonPath('message', 'Stay access unavailable.');
    }
    expect(BookingPreCheckInToken::query()->count())->toBe(0);
    $this->postJson($this->access, ['short_code' => strtolower($this->reservation->short_code), 'email' => 'TRUSTED.BOOKER@example.test'])
        ->assertOk()->assertJsonPath('redirect', $this->stay);
    $this->get($this->stay)->assertOk()->assertInertia(fn (Assert $page) => $page->component('self-check-in/stay')
        ->where('stay.arrivalDate', '2026-06-10')->where('checkedIn', false)->where('doorLocks', false)
        ->missing('stay.unitId')->missing('stay.email')->missing('auth')->etc());
});

it('lists only receipts for the verified unit and refuses a different receipt', function (): void {
    $own = Payment::factory()->for(Folio::factory()->forUnit($this->unit))->create();
    $other = Payment::factory()->create();
    $this->postJson($this->access, ['short_code' => $this->reservation->short_code, 'email' => 'trusted.booker@example.test'])->assertOk();
    $this->getJson(route('self-check-in.bill', $this->property))->assertOk()
        ->assertJsonPath('receipts', [['id' => $own->id, 'number' => $own->receipt_number]]);
    $this->getJson(route('self-check-in.receipt', [$this->property, $own->id]))->assertOk()->assertJsonPath('amount', $own->amount);
    $this->getJson(route('self-check-in.receipt', [$this->property, $other->id]))->assertNotFound();
});

it('fails closed for a missing trusted email and an ambiguous multi-room reservation', function (): void {
    $input = ['short_code' => $this->reservation->short_code, 'email' => 'trusted.booker@example.test'];
    $this->reservation->booker()->update(['email' => null]);
    $this->postJson($this->access, $input)->assertNotFound();
    $this->reservation->booker()->update(['email' => 'trusted.booker@example.test']);
    ReservationUnit::factory()->for($this->property)->for($this->reservation)->create([
        'room_type_id' => $this->unit->room_type_id, 'rate_plan_id' => $this->unit->rate_plan_id,
        'arrival_date' => $this->unit->arrival_date, 'departure_date' => $this->unit->departure_date,
        'status' => UnitStatus::Confirmed,
    ]);
    $this->postJson($this->access, $input)->assertNotFound();
    expect(BookingPreCheckInToken::query()->count())->toBe(0);
    $token = app(IssueStayLink::class)($this->property, $this->reservation->id, $this->unit->id, false);
    $this->postJson($this->access, ['token' => $token])->assertOk();
    $this->get($this->stay)->assertOk();
});

it('redeems a link once and revokes both the grant and link on rotation or revocation', function (): void {
    $issue = app(IssueStayLink::class);
    $token = $issue($this->property, $this->reservation->id, $this->unit->id, false);
    $grant = BookingPreCheckInToken::query()->sole();
    expect($grant->token_hash)->toBe(hash('sha256', $token))->not->toBe($token);
    $this->postJson($this->access.'?token='.$token)->assertNotFound();
    $this->postJson($this->access, ['token' => $token])->assertOk()->assertDontSee($token);
    $this->get($this->stay)->assertOk()->assertDontSee($token);
    $this->postJson($this->access, ['token' => $token])->assertNotFound();
    $next = $issue($this->property, $this->reservation->id, $this->unit->id, false);
    $this->getJson($this->stay)->assertNotFound();
    $this->postJson($this->access, ['token' => $next])->assertOk();
    $this->get($this->stay.'?stay_id=999999999999999999999999')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('stay.arrivalDate', '2026-06-10')->missing('stay.unitId')->etc());
    app(RevokeStayAccess::class)($this->property, $this->reservation->id, $this->unit->id);
    $this->getJson($this->stay)->assertNotFound();
    $this->postJson($this->access, ['token' => $next])->assertNotFound();
});

it('rejects cross-property access, expired tokens and disabled features', function (): void {
    $other = PropertyTestHelper::createProperty(live: true);
    Feature::for($other)->activate(SelfCheckIn::class);
    $token = app(IssueStayLink::class)($this->property, $this->reservation->id, $this->unit->id, false);
    $this->postJson(route('self-check-in.access', $other), ['token' => $token])->assertNotFound();
    $this->postJson(route('self-check-in.access', $other), [
        'short_code' => $this->reservation->short_code, 'email' => 'trusted.booker@example.test',
    ])->assertNotFound();
    BookingPreCheckInToken::query()->update(['expires_at' => now()]);
    $this->postJson($this->access, ['token' => $token])->assertNotFound();
    Feature::for($this->property)->deactivate(SelfCheckIn::class);
    $this->getJson(route('self-check-in.entry', $this->property))->assertNotFound();
    $this->postJson($this->access, ['short_code' => $this->reservation->short_code, 'email' => 'trusted.booker@example.test'])->assertNotFound();
});

it('never transfers an authenticated grant to another property and stops serving it at expiry', function (): void {
    $other = PropertyTestHelper::createProperty(live: true);
    Feature::for($other)->activate(SelfCheckIn::class);
    $token = app(IssueStayLink::class)($this->property, $this->reservation->id, $this->unit->id, false);
    $this->postJson($this->access, ['token' => $token])->assertOk();
    $this->getJson(route('self-check-in.stay', $other))->assertNotFound();
    $this->get($this->stay)->assertOk();
    $this->travelTo(CarbonImmutable::parse('2026-06-12 16:00:00 UTC'));
    $this->getJson($this->stay)->assertNotFound();
});

it('requires staff permission and scopes link issue and revoke to the named reservation and property', function (): void {
    $owner = PropertyTestHelper::addStaff($this->property);
    $unauthorized = PropertyTestHelper::addStaff($this->property, DefaultRoleEnum::Housekeeping);
    $other = PropertyTestHelper::createProperty(live: true);
    $foreign = ReservationUnit::factory()->for($other)->create();
    $params = ['property' => $this->property, 'reservation' => $this->reservation->id, 'unit' => $this->unit->id];
    $issue = route('reservations.units.self-check-in.issue', $params);
    $revoke = route('reservations.units.self-check-in.revoke', $params);
    $foreignIssue = route('reservations.units.self-check-in.issue', [...$params, 'reservation' => $foreign->reservation_id, 'unit' => $foreign->id]);
    $this->actingAs($unauthorized)->postJson($issue)->assertForbidden();
    $this->deleteJson($revoke)->assertForbidden();
    $this->actingAs($owner)->postJson($foreignIssue)->assertNotFound();
    $this->postJson($issue)->assertNoContent();
    $grant = BookingPreCheckInToken::query()->sole();
    expect($grant->reservation_unit_id)->toBe($this->unit->id);
    $this->deleteJson($revoke)->assertNoContent();
    expect($grant->refresh()->revoked_at)->not->toBeNull();
});

it('requires platform admin with two-factor to switch off guest access to a live grant', function (): void {
    $url = route('admin.properties.self-check-in.feature', $this->property);
    $member = PropertyTestHelper::addStaff($this->property);
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $credentials = ['short_code' => $this->reservation->short_code, 'email' => 'trusted.booker@example.test'];
    $this->postJson($this->access, $credentials)->assertOk();
    $this->actingAs($member)->postJson($url, ['enabled' => false])->assertNotFound();
    $this->actingAs($admin)->postJson($url, ['enabled' => false])->assertNoContent();
    $this->getJson($this->stay)->assertNotFound();
});

it('locks both credential modes together despite forged forwarding headers, then resets after the window', function (): void {
    $correct = ['short_code' => $this->reservation->short_code, 'email' => 'trusted.booker@example.test'];
    $this->postJson(route('self-check-in.access', ['property' => 'RH99999999']), ['token' => str_repeat('B', 43)])
        ->assertNotFound()->assertJsonPath('message', 'Stay access unavailable.');
    for ($i = 0; $i < 8; $i++) {
        $this->postJson($this->access, ['short_code' => 'ZZZZZZ', 'email' => 'unknown@example.test'], ['X-Forwarded-For' => '192.0.2.'.$i])
            ->assertNotFound();
    }
    $this->postJson($this->access, $correct)->assertOk();
    $this->postJson($this->access, ['token' => str_repeat('A', 43)], ['X-Forwarded-For' => '192.0.2.200'])->assertNotFound();
    $blocked = $this->postJson($this->access, $correct, ['X-Forwarded-For' => '192.0.2.201'])->assertTooManyRequests();
    expect((int) $blocked->headers->get('Retry-After'))->toBeGreaterThan(0);
    expect($blocked->headers->get('Cache-Control'))->toContain('no-store');
    $this->travel(6)->minutes();
    $this->postJson($this->access, $correct)->assertOk();
});
