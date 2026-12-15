<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Staff\Role;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

test('property home counts stays for the open business date, not the calendar day', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-11');
    $property = $ctx['property'];
    FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-11', '2026-06-13');
    $other = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property);
    $this->actingAs($owner)->get(route('property.dashboard', $property))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('property/dashboard')->where('businessDate', '2026-06-11')
        ->where('stays.arrivals.remaining', 1)->where('stays.departures.total', 0)->where('stays.in_house', 0));
    $this->get(route('property.dashboard', $other))->assertNotFound();
    PropertyTestHelper::addStaff($other, DefaultRoleEnum::Owner, $owner);
    $this->get(route('property.dashboard', $other))->assertInertia(fn (Assert $page) => $page->where('stays.arrivals.total', 0));
});

test('property home stays private without both operational grants', function (PermissionEnum $grant): void {
    $property = PropertyTestHelper::createProperty(live: true);
    $role = Role::query()->create(['property_id' => $property->id, 'name' => 'Limited view', 'guard_name' => 'web']);
    $role->syncPermissions([$grant->value]);
    $staff = PropertyTestHelper::addStaff($property, $role);
    $this->actingAs($staff)->get(route('property.dashboard', $property))->assertOk()->assertInertia(fn (Assert $page) => $page->where('stays', null));
    if ($grant === PermissionEnum::ReservationsView) {
        $this->get(route('front-desk.dashboard', $property))->assertForbidden();
    }
})->with([PermissionEnum::FrontDeskView, PermissionEnum::ReservationsView]);
