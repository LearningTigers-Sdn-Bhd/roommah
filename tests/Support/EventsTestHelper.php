<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\Events\EventStatus;
use App\Enums\Facilities\FacilityBookingStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Features\Facilities;
use App\Models\Events\Event;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Laravel\Pennant\Feature;

final class EventsTestHelper
{
    /** A live property on business date 2026-12-14 with Facilities on, an owner and a view-only staff member. */
    public static function setup(): array
    {
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-14 10:00:00', 'UTC'));
        $ctx = FrontDeskTestHelper::setupProperty('2026-12-14', autoAssign: false);
        Feature::for($ctx['property'])->activate(Facilities::class);
        Role::query()->where('property_id', $ctx['property']->id)->where('default_role', DefaultRoleEnum::Finance)->firstOrFail()
            ->givePermissionTo(PermissionEnum::EventsView->value);

        return [
            'property' => $ctx['property'],
            'owner' => PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Owner),
            'viewer' => PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Finance),
            'clerk' => PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Housekeeping),
        ];
    }

    /** @param array<string, mixed> $attributes */
    public static function event(Property $property, array $attributes = []): Event
    {
        return Event::factory()->create(['property_id' => $property->id, ...$attributes]);
    }

    public static function folioOf(Event $event): Folio
    {
        return Folio::query()->where('event_id', $event->id)->sole();
    }

    /** @param array<string, mixed> $attributes */
    public static function booking(Event $event, Facility $facility, array $attributes = []): FacilityBooking
    {
        return FacilityBooking::factory()->create([
            'property_id' => $event->property_id,
            'reservation_id' => null,
            'event_id' => $event->id,
            'facility_id' => $facility->id,
            'folio_id' => self::folioOf($event)->id,
            'booking_date' => $event->starts_on->toDateString(),
            'status' => $event->status === EventStatus::Tentative ? FacilityBookingStatus::Tentative : FacilityBookingStatus::Confirmed,
            ...$attributes,
        ]);
    }

    public static function hall(Property $property): Facility
    {
        return Facility::factory()->for($property)->create();
    }

    public static function viewerOf(Property $property): User
    {
        return PropertyTestHelper::addStaff($property, DefaultRoleEnum::Finance);
    }
}
