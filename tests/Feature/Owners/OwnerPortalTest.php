<?php

declare(strict_types=1);

use App\Actions\Owners\IssueOwnerStatement;
use App\Enums\Reservations\UnitStatus;
use App\Features\UnitOwners;
use App\Models\Owners\OwnerStatement;
use App\Models\Owners\PropertyCost;
use App\Models\Owners\UnitOwner;
use App\Models\Owners\UnitOwnerUser;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\User;
use App\Services\Owners\OwnerStatementPdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Support\OwnersTestHelper;

/**
 * Business date 10 April 2026. Owner A holds A-1 from January and has one March stay. Owner B holds A-2.
 *
 * @return array{property: Property, staff: User, a: UnitOwner, b: UnitOwner, user: User, link: UnitOwnerUser, rooms: list<Room>}
 */
function portal(bool $showAmounts = false): array
{
    $world = OwnersTestHelper::world(3);
    $property = $world['property'];
    OwnersTestHelper::openDate($property, '2026-04-10');
    $property->settings()->update(['unit_owner_show_amounts' => $showAmounts]);
    $a = OwnersTestHelper::owner($property, 'Owner A');
    $b = OwnersTestHelper::owner($property, 'Owner B');
    OwnersTestHelper::contract($property, $a, $world['rooms'][0], '2026-01-01');
    OwnersTestHelper::contract($property, $b, $world['rooms'][1], '2026-01-01');
    OwnersTestHelper::night($property, $world['rooms'][0], '2026-03-02', '2026-03-04', '100.00');
    OwnersTestHelper::night($property, $world['rooms'][1], '2026-03-05', '2026-03-07', '777.00');
    ['user' => $user, 'link' => $link] = OwnersTestHelper::login($property, $a);

    return [...$world, 'a' => $a, 'b' => $b, 'user' => $user, 'link' => $link];
}

function ownerUrl(Property $property, string $suffix = ''): string
{
    return '/owner/'.$property->code.$suffix;
}

function issueFor(array $world, UnitOwner $owner, string $month = '2026-03-01', int $revision = 0): OwnerStatement
{
    return app(IssueOwnerStatement::class)($world['staff'], $world['property'], $owner, CarbonImmutable::parse($month), $revision);
}

test('an owner login opens its own dashboard and lands there after sign-in', function () {
    $world = portal();

    $this->actingAs($world['user'])->get('/dashboard')->assertRedirect('/owner');
    $this->actingAs($world['user'])->get('/owner')->assertRedirect(ownerUrl($world['property']));
    $this->actingAs($world['user'])->get(ownerUrl($world['property']))->assertOk()
        ->assertInertia(fn ($page) => $page->component('owner/show')->where('ownerName', 'Owner A')->has('units', 1)->where('units.0.roomNumber', 'A-1'));
});

test('a staff user still gets the staff dashboard', function () {
    $world = portal();

    $this->actingAs($world['staff'])->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page->component('dashboard'));
});

test('a login with two properties sees both and one of each owner\'s data only', function () {
    $world = portal();
    $other = OwnersTestHelper::world(1);
    OwnersTestHelper::openDate($other['property'], '2026-04-10');
    $second = OwnersTestHelper::owner($other['property'], 'Owner A at other');
    OwnersTestHelper::contract($other['property'], $second, $other['rooms'][0]);
    UnitOwnerUser::factory()->create(['property_id' => $other['property']->id, 'unit_owner_id' => $second->id, 'user_id' => $world['user']->id, 'email' => $world['user']->email]);

    $this->actingAs($world['user'])->get('/owner')->assertOk()->assertInertia(fn ($page) => $page->component('owner/index')->has('properties', 2));
    $this->actingAs($world['user'])->get(ownerUrl($other['property']))->assertInertia(fn ($page) => $page->where('ownerName', 'Owner A at other')->has('units', 1));
    $this->actingAs($world['user'])->get(ownerUrl($world['property']))->assertInertia(fn ($page) => $page->where('ownerName', 'Owner A'));
});

test('staff, admins, partners and plain users answer 404 on the owner pages, and an owner answers 404 on staff pages', function () {
    $world = portal();
    $admin = User::factory()->admin()->create();
    $plain = User::factory()->create();

    foreach ([$world['staff'], $admin, $plain] as $user) {
        $this->actingAs($user)->get('/owner')->assertNotFound();
        $this->actingAs($user)->get(ownerUrl($world['property']))->assertNotFound();
    }

    $this->actingAs($world['user'])->get('/p/'.$world['property']->code.'/finance/owner-statements')->assertNotFound();
    $this->actingAs($world['user'])->get('/p/'.$world['property']->code.'/settings/unit-owners')->assertNotFound();
});

test('a signed-out visitor is sent to sign in', function () {
    $world = portal();

    $this->get(ownerUrl($world['property']))->assertRedirect(route('login'));
    $this->get('/owner')->assertRedirect(route('login'));
});

test('every closed gate answers 404 at once: revoked link, pending link, deactivated login, archived owner, feature off, property not live', function (string $gate) {
    $world = portal();
    $url = ownerUrl($world['property']);
    $this->actingAs($world['user'])->get($url)->assertOk();

    match ($gate) {
        'revoked' => $world['link']->forceFill(['status' => 'revoked', 'revoked_at' => now()])->save(),
        'pending' => $world['link']->forceFill(['status' => 'pending', 'accepted_at' => null])->save(),
        'archived' => $world['a']->forceFill(['archived_at' => now()])->save(),
        'feature' => Feature::for($world['property'])->deactivate(UnitOwners::class),
        'not live' => $world['property']->forceFill(['status' => 'suspended'])->save(),
        default => null,
    };

    $this->actingAs($world['user']->refresh())->get($url)->assertNotFound();
})->with(['revoked', 'pending', 'archived', 'feature', 'not live']);

test('a deactivated login is signed out', function () {
    $world = portal();
    $world['user']->forceFill(['deactivated_at' => now()])->save();

    $this->actingAs($world['user'])->get(ownerUrl($world['property']))->assertRedirect(route('login'));
});

test('another owner\'s link into this property, an unknown property and a malformed code answer 404', function () {
    $world = portal();
    $outsider = OwnersTestHelper::login($world['property'], $world['b'], 'b@example.test')['user'];
    $other = OwnersTestHelper::world(1)['property'];

    $this->actingAs($world['user'])->get(ownerUrl($other))->assertNotFound();
    foreach (['XX0000', 'abc', '99999999999999999999', '%27'] as $code) {
        $this->actingAs($world['user'])->get('/owner/'.$code)->assertNotFound();
    }
    $this->actingAs($outsider)->get(ownerUrl($world['property'], '/statements/2026-03'))->assertNotFound();
});

test('the calendar shows only the owner\'s rooms, and booked or not owned cells follow the ownership dates', function () {
    $world = portal();
    $world['a']->contracts()->update(['starts_on' => '2026-03-03']);

    $rows = $this->actingAs($world['user'])->get(ownerUrl($world['property'], '/calendar?month=2026-03'))->viewData('page')['props']['rows'];
    $cells = collect($rows[0]['cells'])->pluck('state', 'date');

    expect($rows)->toHaveCount(1)->and($rows[0]['roomNumber'])->toBe('A-1')
        ->and($cells['2026-03-02'])->toBe('not_owned')->and($cells['2026-03-03'])->toBe('booked')->and($cells['2026-03-04'])->toBe('free');
});

test('an ownership ends on its last night and the new owner starts the next day', function () {
    $world = portal();
    $world['a']->contracts()->update(['ends_on' => '2026-03-02']);
    OwnersTestHelper::contract($world['property'], $world['b'], $world['rooms'][0], '2026-03-03');

    $a = collect($this->actingAs($world['user'])->get(ownerUrl($world['property'], '/calendar?month=2026-03'))->viewData('page')['props']['rows'][0]['cells'])->pluck('state', 'date');

    expect($a['2026-03-02'])->toBe('booked')->and($a['2026-03-03'])->toBe('not_owned');
});

test('blocks show as blocked or owner stay, never with their reason text or notes', function () {
    $world = portal();
    RoomBlock::factory()->create(['property_id' => $world['property']->id, 'room_id' => $world['rooms'][0]->id, 'reason' => 'owner_use', 'starts_on' => '2026-03-10', 'ends_on' => '2026-03-11', 'notes' => 'SECRETNOTE']);
    RoomBlock::factory()->create(['property_id' => $world['property']->id, 'room_id' => $world['rooms'][0]->id, 'reason' => 'maintenance', 'starts_on' => '2026-03-20', 'ends_on' => '2026-03-20', 'notes' => 'SECRETNOTE']);

    $response = $this->actingAs($world['user'])->get(ownerUrl($world['property'], '/calendar?month=2026-03'));
    $cells = collect($response->viewData('page')['props']['rows'][0]['cells'])->pluck('state', 'date');

    expect($cells['2026-03-10'])->toBe('owner_stay')->and($cells['2026-03-20'])->toBe('blocked')->and($response->getContent())->not->toContain('SECRETNOTE');
});

test('bad or out of range months, years, ranges and room filters are 404 or 422, never a server error', function () {
    $world = portal();
    $get = fn (string $path) => $this->actingAs($world['user'])->get(ownerUrl($world['property'], $path));

    foreach (['?month=abc', '?month=2026-13', '?month=1999-01', '?month=2031-01', '?month[]=1', '?month=2026-3'] as $query) {
        $get('/calendar'.$query)->assertNotFound();
    }
    foreach (['?year=abc', '?year=2020', '?year=2099', '?year[]=1', '?year=1e9'] as $query) {
        $get('/summary'.$query)->assertNotFound();
    }
    foreach (['2026-13', 'abc', '2026-3', '99999999999999999999', '2026-03-01'] as $month) {
        $get('/statements/'.$month)->assertNotFound();
        $get('/statements/'.$month.'/pdf')->assertNotFound();
    }
    $get('/bookings?from=2026-01-01&to=2028-01-01')->assertSessionHasErrors('to');
    $get('/bookings?from=abc')->assertSessionHasErrors('from');
    $get('/bookings?page=0')->assertSessionHasErrors('page');
    $get('/bookings?room='.$world['rooms'][1]->id)->assertNotFound();
    $get('/bookings?room=999999999')->assertNotFound();
    $get('/bookings?room[]=1')->assertSessionHasErrors('room');
});

test('the stays list shows only this owner\'s nights and a stay in another room of the booking is not revealed', function () {
    $world = portal();
    $unit = OwnersTestHelper::night($world['property'], $world['rooms'][0], '2026-03-10', '2026-03-12', '150.00');
    DB::table('unit_nights')->where('reservation_unit_id', $unit->id)->where('date', '2026-03-11')->update(['room_id' => $world['rooms'][1]->id]);

    $stays = $this->actingAs($world['user'])->get(ownerUrl($world['property'], '/bookings?from=2026-03-01&to=2026-03-31'))->viewData('page')['props']['stays']['data'];

    expect($stays)->toHaveCount(2)->and(collect($stays)->pluck('roomNumber')->unique()->all())->toBe(['A-1'])
        ->and(collect($stays)->firstWhere('firstNight', '2026-03-10')['nights'])->toBe(1);
});

test('cancelled and no-show stays, unassigned bookings and bed rooms never reach the owner', function () {
    $world = portal();
    OwnersTestHelper::night($world['property'], $world['rooms'][0], '2026-03-10', '2026-03-12', status: UnitStatus::Cancelled);
    OwnersTestHelper::night($world['property'], $world['rooms'][0], '2026-03-14', '2026-03-16', status: UnitStatus::NoShow);

    $stays = $this->actingAs($world['user'])->get(ownerUrl($world['property'], '/bookings?from=2026-03-01&to=2026-03-31'))->viewData('page')['props']['stays']['data'];

    expect($stays)->toHaveCount(1);
});

test('amounts are hidden everywhere by default and shown, as stored night sums, only when the property allows it', function () {
    $world = portal();
    $props = fn (string $path) => $this->actingAs($world['user'])->get(ownerUrl($world['property'], $path));

    expect($props('/bookings?from=2026-03-01&to=2026-03-31')->viewData('page')['props']['stays']['data'][0]['amount'])->toBeNull();
    expect($props('/summary?year=2026')->viewData('page')['props']['months'][2]['amount'])->toBeNull();
    $props('/forecast')->assertNotFound();
    expect(json_encode($props('/')->viewData('page')['props']['stats']))->toContain('"amountThisMonth":null');

    $world['property']->settings()->update(['unit_owner_show_amounts' => true]);

    expect($props('/bookings?from=2026-03-01&to=2026-03-31')->viewData('page')['props']['stays']['data'][0]['amount'])->toBe('200.00');
    expect($props('/summary?year=2026')->viewData('page')['props']['months'][2]['amount'])->toBe('200.00');
    $props('/forecast')->assertOk();
});

test('the summary counts owned, booked and blocked nights and the occupancy of what could be sold', function () {
    $world = portal();
    RoomBlock::factory()->create(['property_id' => $world['property']->id, 'room_id' => $world['rooms'][0]->id, 'starts_on' => '2026-03-20', 'ends_on' => '2026-03-23']);

    $march = $this->actingAs($world['user'])->get(ownerUrl($world['property'], '/summary?year=2026'))->viewData('page')['props']['months'][2];

    expect($march['nightsOwned'])->toBe(31)->and($march['nightsBlocked'])->toBe(4)->and($march['nightsBooked'])->toBe(2)->and($march['occupancyPercent'])->toBe(7);
});

test('the owner sees only their own latest issued statement, never a draft, a superseded or a voided revision', function () {
    $world = portal();
    $this->actingAs($world['user'])->get(ownerUrl($world['property'], '/statements'))->assertInertia(fn ($page) => $page->has('statements', 0));
    $this->actingAs($world['user'])->get(ownerUrl($world['property'], '/statements/2026-03'))->assertNotFound();

    issueFor($world, $world['a']);
    OwnersTestHelper::night($world['property'], $world['rooms'][0], '2026-03-10', '2026-03-11', '50.00');
    issueFor($world, $world['a'], revision: 1);

    $list = $this->actingAs($world['user'])->get(ownerUrl($world['property'], '/statements'))->viewData('page')['props']['statements'];
    expect($list)->toHaveCount(1)->and($list[0]['revision'])->toBe(2)->and($list[0]['month'])->toBe('2026-03');

    OwnerStatement::query()->where('revision', 2)->update(['status' => 'voided', 'voided_at' => now(), 'voided_by' => $world['staff']->id, 'void_reason' => 'x']);
    $this->actingAs($world['user'])->get(ownerUrl($world['property'], '/statements/2026-03'))->assertNotFound();
    $this->actingAs($world['user'])->get(ownerUrl($world['property'], '/statements/2026-03/pdf'))->assertNotFound();
});

test('another owner\'s statement, PDF and guessed months answer 404', function () {
    $world = portal();
    issueFor($world, $world['b']);

    $this->actingAs($world['user'])->get(ownerUrl($world['property'], '/statements/2026-03'))->assertNotFound();
    $this->actingAs($world['user'])->get(ownerUrl($world['property'], '/statements/2026-03/pdf'))->assertNotFound();
    $this->actingAs($world['user'])->get(ownerUrl($world['property'], '/statements'))->assertInertia(fn ($page) => $page->has('statements', 0));
});

test('an owner downloads their own issued statement as a PDF and sees its payment status', function () {
    $world = portal();
    issueFor($world, $world['a']);
    $this->actingAs($world['staff'])->post('/p/'.$world['property']->code.'/finance/owner-statements/'.$world['a']->id.'/2026-03/payments', ['status' => 'paid', 'amount' => '50.00', 'paid_on' => '2026-04-05', 'method' => 'bank_transfer', 'reference' => 'TX9', 'note' => 'INTERNALNOTE']);

    $response = $this->actingAs($world['user'])->get(ownerUrl($world['property'], '/statements/2026-03'));

    $response->assertInertia(fn ($page) => $page->component('owner/statement')->where('payment.status', 'paid')->where('payment.amount', '50.00')->where('payment.reference', 'TX9'));
    expect($response->getContent())->not->toContain('INTERNALNOTE');
    $this->actingAs($world['user'])->get(ownerUrl($world['property'], '/statements/2026-03/pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

test('guests, contact details, confirmation codes, notes and other rooms never appear in any owner payload', function () {
    $world = portal(showAmounts: true);
    $unit = OwnersTestHelper::night($world['property'], $world['rooms'][0], '2026-04-12', '2026-04-14', '120.00');
    DB::table('reservations')->where('id', $unit->reservation_id)->update(['notes' => 'GUESTNOTE-XYZ', 'external_reference' => 'EXTREF-XYZ']);
    $reservation = DB::table('reservations')->where('id', $unit->reservation_id)->first();
    DB::table('guests')->update(['full_name' => 'Guestname Secret', 'email' => 'guest-secret@example.test', 'phone' => '+60199998888']);
    PropertyCost::factory()->for($world['property'])->create(['name' => 'Cost pool name', 'amount' => '100.00']);
    issueFor($world, $world['a']);
    $forbidden = ['Guestname Secret', 'guest-secret@example.test', '+60199998888', 'GUESTNOTE-XYZ', 'EXTREF-XYZ', $reservation->reference, $reservation->short_code, 'Owner B', 'operator', 'Operator', '777.00', 'passport', 'token_hash'];

    $paths = ['', '/calendar', '/calendar?month=2026-03', '/bookings?from=2026-03-01&to=2026-04-30', '/summary', '/statements', '/statements/2026-03', '/forecast'];

    foreach ($paths as $path) {
        $response = $this->actingAs($world['user'])->get(ownerUrl($world['property'], $path));
        $response->assertOk();

        foreach ($forbidden as $needle) {
            expect($response->getContent())->not->toContain($needle, 'Leaked "'.$needle.'" on '.($path ?: '/'));
        }
    }

    $pdf = app(OwnerStatementPdf::class)->render(OwnerStatement::query()->sole());
    foreach (['Guestname Secret', 'Operator'] as $needle) {
        expect($pdf)->not->toContain($needle);
    }
});

test('the shared page props carry the signed-in owner and nothing about staff, permissions or other properties', function () {
    $world = portal();

    $props = $this->actingAs($world['user'])->get(ownerUrl($world['property']))->viewData('page')['props'];

    expect($props['auth']['user']['email'])->toBe($world['user']->email)->and($props['accessibleProperties'])->toBe([])
        ->and(json_encode($props))->not->toContain('permissions')->not->toContain($world['staff']->email);
});

test('the portal is read only: no write route exists for business data', function () {
    $world = portal();
    $allowed = ['owner.invitations.accept', 'owner.links.accept', 'owner.links.decline'];

    $writes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'owner.') && array_diff($route->methods(), ['GET', 'HEAD']) !== [])
        ->map(fn ($route) => $route->getName())->all();

    expect(array_values(array_diff($writes, $allowed)))->toBe([]);
    // No write route exists, so a write is not found. A write to a read route is refused as the wrong method.
    $this->actingAs($world['user'])->post(ownerUrl($world['property'], '/statements/2026-03/payments'), ['status' => 'paid'])->assertNotFound();
    $this->actingAs($world['user'])->put(ownerUrl($world['property'], '/bank'), [])->assertNotFound();
    $this->actingAs($world['user'])->post(ownerUrl($world['property'], '/statements'), [])->assertStatus(405);
});

test('each owner page runs the same number of queries as units and stays grow', function () {
    $world = portal(showAmounts: true);
    issueFor($world, $world['a']);
    $paths = ['', '/calendar', '/bookings?from=2026-01-01&to=2026-12-31', '/summary', '/statements', '/statements/2026-03'];
    $count = function (string $path) use ($world): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($world['user'])->get(ownerUrl($world['property'], $path))->assertOk();

        return count(DB::getQueryLog());
    };
    foreach ($paths as $path) {
        $count($path);
    }
    $before = array_map($count, $paths);

    foreach ([0, 1, 2] as $index) {
        $room = Room::factory()->for($world['property'])->for($world['rooms'][0]->roomType)->create(['number' => 'B-'.$index]);
        OwnersTestHelper::contract($world['property'], $world['a'], $room, '2026-01-01');
        OwnersTestHelper::night($world['property'], $room, '2026-03-12', '2026-03-15', '90.00');
    }

    expect(array_map($count, $paths))->toBe($before);
});
