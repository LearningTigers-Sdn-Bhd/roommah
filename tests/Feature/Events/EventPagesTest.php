<?php

declare(strict_types=1);

use App\Enums\Events\EventStatus;
use App\Enums\Facilities\FacilityBookingStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Features\Facilities;
use App\Models\Companies\Company;
use App\Models\Events\Event;
use App\Models\Folio\FolioLine;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Support\EventsTestHelper as Events;
use Tests\Support\PropertyTestHelper;

function eventPayload(array $overrides = []): array
{
    return [...[
        'name' => 'WWF field team lunch', 'payer_type' => 'guest', 'starts_on' => '2026-12-20', 'ends_on' => '2026-12-21', 'status' => 'confirmed',
    ], ...$overrides];
}

test('the event pages need events.view and the Facilities feature', function () {
    ['property' => $property, 'owner' => $owner, 'clerk' => $clerk] = Events::setup();
    $event = Events::event($property);

    $this->actingAs($clerk)->get(route('events.index', $property->code))->assertForbidden();
    $this->actingAs($clerk)->get(route('events.show', [$property->code, $event]))->assertForbidden();
    $this->actingAs($clerk)->get(route('events.bookings', [$property->code, $event]))->assertForbidden();

    Feature::for($property)->deactivate(Facilities::class);

    foreach ([route('events.index', $property->code), route('events.create', $property->code), route('events.show', [$property->code, $event]),
        route('events.bookings', [$property->code, $event]), route('events.booking-summary', [$property->code, $event])] as $url) {
        $this->actingAs($owner)->get($url)->assertNotFound();
    }
});

test('an event of another property is not found', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    $foreign = Event::factory()->create();
    $payload = eventPayload(['payer_guest_id' => Guest::factory()->create(['property_id' => $property->id])->id]);

    foreach (['events.show', 'events.bookings', 'events.booking-summary'] as $name) {
        $this->actingAs($owner)->get(route($name, [$property->code, $foreign]))->assertNotFound();
    }
    $this->actingAs($owner)->put(route('events.update', [$property->code, $foreign]), $payload)->assertNotFound();
    $this->actingAs($owner)->post(route('events.confirm', [$property->code, $foreign]))->assertNotFound();
    $this->actingAs($owner)->post(route('events.cancel', [$property->code, $foreign]))->assertNotFound();

    expect($foreign->refresh()->status)->toBe(EventStatus::Confirmed);
});

test('the Events list shows this month with each folio balance, and filters', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    $wedding = Events::event($property, ['name' => 'Wedding', 'starts_on' => '2026-12-18', 'ends_on' => '2026-12-18']);
    Events::event($property, ['name' => 'Year-end dinner', 'starts_on' => '2027-01-12', 'ends_on' => '2027-01-12', 'status' => EventStatus::Tentative]);
    FolioLine::factory()->create(['property_id' => $property->id, 'folio_id' => Events::folioOf($wedding)->id, 'amount' => '1080.00', 'unit_amount' => '1080.00']);

    $this->actingAs($owner)->get(route('events.index', $property->code))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('events/index')
            ->where('canManage', true)
            ->where('filters.period', 'this_month')
            ->has('events.data', 1)
            ->where('events.data.0.id', $wedding->id)
            ->where('events.data.0.balance', '1080.00')
            ->where('events.data.0.status', 'confirmed'));

    $this->actingAs($owner)->get(route('events.index', [$property->code, 'filter' => ['period' => 'all', 'search' => 'year-end']]))
        ->assertInertia(fn (Assert $page) => $page->has('events.data', 1)->where('events.data.0.name', 'Year-end dinner')->where('events.data.0.balance', '0.00'));
    $this->actingAs($owner)->get(route('events.index', [$property->code, 'filter' => ['period' => 'all', 'status' => 'tentative']]))
        ->assertInertia(fn (Assert $page) => $page->has('events.data', 1)->where('events.data.0.status', 'tentative'));
    $this->actingAs($owner)->get(route('events.index', [$property->code, 'filter' => ['period' => 'all', 'search' => $wedding->number]]))
        ->assertInertia(fn (Assert $page) => $page->has('events.data', 1)->where('events.data.0.id', $wedding->id));
    $this->actingAs(Events::viewerOf($property))->get(route('events.index', $property->code))
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false));
});

test('the Events list never shows another property and its query count does not grow with rows', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    Event::factory()->create();
    Events::event($property);
    Events::event($property, ['payer_company_id' => Company::factory()->create(['property_id' => $property->id])->id, 'payer_guest_id' => null]);
    $count = function () use ($owner, $property): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($owner)->get(route('events.index', $property->code))->assertOk();

        return count(DB::getQueryLog());
    };
    $count();
    $one = $count();

    foreach (range(1, 6) as $i) {
        Events::event($property, ['payer_company_id' => Company::factory()->create(['property_id' => $property->id])->id, 'payer_guest_id' => null]);
    }

    expect($count())->toBe($one);
    $this->actingAs($owner)->get(route('events.index', $property->code))
        ->assertInertia(fn (Assert $page) => $page->has('events.data', 8));
});

test('New event is a page that needs events.manage', function () {
    ['property' => $property, 'owner' => $owner, 'viewer' => $viewer] = Events::setup();

    $this->actingAs($viewer)->get(route('events.create', $property->code))->assertForbidden();
    $this->actingAs($owner)->get(route('events.create', $property->code))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('events/create')
            ->where('defaultDate', '2026-12-14')
            ->where('canViewCompany', true)
            ->has('statuses', 2));
});

test('staff create an event for a guest and for a company, and land on the event', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    $guest = Guest::factory()->create(['property_id' => $property->id]);
    $company = Company::factory()->create(['property_id' => $property->id]);

    $this->actingAs($owner)->post(route('events.store', $property->code), eventPayload(['payer_guest_id' => $guest->id]))
        ->assertSessionHasNoErrors();
    $event = Event::query()->sole();
    expect($event->payer_guest_id)->toBe($guest->id)->and($event->property_id)->toBe($property->id);

    $this->actingAs($owner)->post(route('events.store', $property->code), eventPayload(['payer_type' => 'company', 'payer_company_id' => $company->id, 'payer_guest_id' => $guest->id]))
        ->assertRedirect();
    $second = Event::query()->where('payer_company_id', $company->id)->sole();
    expect($second->payer_guest_id)->toBeNull()
        ->and(Events::folioOf($second)->payer_company_id)->toBe($company->id);
});

test('a new event that starts on or before the business date must be Confirmed', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    $guest = Guest::factory()->create(['property_id' => $property->id]);
    $payload = eventPayload(['payer_guest_id' => $guest->id, 'status' => 'tentative', 'starts_on' => '2026-12-13', 'ends_on' => '2026-12-14']);

    $this->actingAs($owner)->post(route('events.store', $property->code), $payload)->assertSessionHasErrors('status');
    $this->actingAs($owner)->post(route('events.store', $property->code), [...$payload, 'starts_on' => '2026-12-14'])->assertSessionHasErrors('status');
    expect(Event::query()->exists())->toBeFalse();

    $this->actingAs($owner)->post(route('events.store', $property->code), [...$payload, 'starts_on' => '2026-12-15', 'ends_on' => '2026-12-15'])->assertSessionHasNoErrors();
    $this->actingAs($owner)->post(route('events.store', $property->code), [...$payload, 'status' => 'confirmed'])->assertSessionHasNoErrors();
    expect(Event::query()->count())->toBe(2);
});

test('the event form checks the payer, the dates and the status', function () {
    ['property' => $property, 'owner' => $owner, 'viewer' => $viewer] = Events::setup();
    $foreignGuest = Guest::factory()->create(['property_id' => Property::factory()->create()->id]);
    $foreignCompany = Company::factory()->create();
    $clerk = Events::viewerOf($property);
    $clerk->unsetRelation('roles');

    $this->actingAs($owner)->post(route('events.store', $property->code), eventPayload(['payer_guest_id' => $foreignGuest->id, 'ends_on' => '2026-12-19', 'status' => 'completed']))
        ->assertSessionHasErrors(['payer_guest_id', 'ends_on', 'status']);
    $this->actingAs($owner)->post(route('events.store', $property->code), eventPayload(['payer_type' => 'company', 'payer_company_id' => $foreignCompany->id]))
        ->assertSessionHasErrors('payer_company_id');
    $this->actingAs($owner)->post(route('events.store', $property->code), eventPayload(['name' => ' ', 'payer_guest_id' => '']))
        ->assertSessionHasErrors(['name', 'payer_guest_id']);

    expect(Event::query()->count())->toBe(0);
});

test('a staff member without company.view cannot pick a company payer', function () {
    ['property' => $property] = Events::setup();
    $role = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::Finance)->firstOrFail();
    $role->givePermissionTo(PermissionEnum::EventsManage->value);
    $role->revokePermissionTo(PermissionEnum::CompanyView->value);
    $staff = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Finance);
    $company = Company::factory()->create(['property_id' => $property->id]);

    $this->actingAs($staff)->post(route('events.store', $property->code), eventPayload(['payer_type' => 'company', 'payer_company_id' => $company->id]))
        ->assertSessionHasErrors('payer_type');
    expect(Event::query()->count())->toBe(0);
});

test('the event page shows its folio, and the bookings and summary answer JSON', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    $event = Events::event($property, ['status' => EventStatus::Tentative]);
    $folio = Events::folioOf($event);
    $hall = Events::hall($property);
    Events::booking($event, $hall);
    Events::booking($event, $hall, ['starts_at' => '13:00:00', 'ends_at' => '15:00:00', 'status' => FacilityBookingStatus::Cancelled, 'cancelled_at' => now()]);
    Events::booking($event, $hall, ['starts_at' => '16:00:00', 'ends_at' => '17:00:00']);

    $this->actingAs($owner)->get(route('events.show', [$property->code, $event]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('events/show')
            ->where('event.number', $event->number)
            ->where('event.canConfirm', true)
            ->where('event.canCancel', true)
            ->where('event.canEdit', true)
            ->where('folio.id', $folio->id)
            ->has('folio.rows')->has('folio.paymentMethods')->has('folio.chargeItems')->has('folio.discounts')
            ->where('facilities.0.id', $hall->id)
            ->where('folio.balance', '0.00'));

    $this->actingAs($owner)->getJson(route('events.bookings', [$property->code, $event]))
        ->assertOk()->assertJsonCount(3, 'bookings')->assertJsonPath('bookings.2.status', 'cancelled')->assertJsonPath('bookings.0.facilityName', $hall->name);

    $this->actingAs($owner)->getJson(route('events.booking-summary', [$property->code, $event]))
        ->assertOk()->assertJsonCount(2, 'facilities')->assertJsonPath('reference', $event->number)->assertJsonPath('showPrices', true)->assertJsonPath('scheduledBeforeTax', '0.00');
});

test('the booking summary can leave prices out only for a company payer', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    $hall = Events::hall($property);
    $guestEvent = Events::event($property);
    $companyEvent = Events::event($property, ['payer_guest_id' => null, 'payer_company_id' => Company::factory()->create(['property_id' => $property->id])->id]);
    Events::booking($guestEvent, $hall);
    Events::booking($companyEvent, $hall, ['starts_at' => '13:00:00', 'ends_at' => '15:00:00']);

    $this->actingAs($owner)->getJson(route('events.booking-summary', [$property->code, $guestEvent, 'prices' => 0]))
        ->assertJsonPath('showPrices', true)->assertJsonPath('facilities.0.amount', '1500.00')->assertJsonPath('scheduledBeforeTax', '1500.00');
    $this->actingAs($owner)->getJson(route('events.booking-summary', [$property->code, $companyEvent, 'prices' => 0]))
        ->assertJsonPath('showPrices', false)->assertJsonPath('facilities.0.amount', null)->assertJsonPath('balance', null);
});

test('confirm, cancel and edit need events.manage', function () {
    ['property' => $property, 'owner' => $owner, 'viewer' => $viewer] = Events::setup();
    $event = Events::event($property, ['status' => EventStatus::Tentative]);
    $payload = eventPayload(['payer_guest_id' => $event->payer_guest_id]);

    $this->actingAs($viewer)->post(route('events.confirm', [$property->code, $event]))->assertForbidden();
    $this->actingAs($viewer)->post(route('events.cancel', [$property->code, $event]))->assertForbidden();
    $this->actingAs($viewer)->put(route('events.update', [$property->code, $event]), $payload)->assertForbidden();

    $this->actingAs($owner)->put(route('events.update', [$property->code, $event]), [...$payload, 'name' => 'Renamed'])->assertSessionHasNoErrors();
    $this->actingAs($owner)->post(route('events.confirm', [$property->code, $event]))->assertRedirect();
    expect($event->refresh()->status)->toBe(EventStatus::Confirmed)->and($event->name)->toBe('Renamed');

    $this->actingAs($owner)->post(route('events.cancel', [$property->code, $event]))->assertRedirect();
    expect($event->refresh()->status)->toBe(EventStatus::Cancelled);

    $this->actingAs($owner)->from('/back')->post(route('events.cancel', [$property->code, $event]))->assertRedirect('/back');
    expect($event->refresh()->status)->toBe(EventStatus::Cancelled);
});
