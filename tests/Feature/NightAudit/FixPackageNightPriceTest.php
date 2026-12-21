<?php

declare(strict_types=1);

use App\Actions\Folio\PostRoomCharges;
use App\Enums\Rates\PackageUnit;
use App\Enums\Rates\PricingBasis;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\PermissionEnum;
use App\Features\Packages;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Folio\FolioLine;
use App\Models\NightAudit\NightAudit;
use App\Models\NightAudit\NightAuditException;
use App\Models\Rates\RatePlanInclusion;
use App\Models\Staff\Role;
use Carbon\CarbonImmutable;
use Laravel\Pennant\Feature;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
});

/** A two-night package stay whose first night (10.00) cannot cover its 100.00 inclusion. */
function underPricedPackage(): array
{
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-11');
    $property = $ctx['property'];
    Feature::for($property)->activate(Packages::class);
    $ctx['ratePlan']->forceFill(['pricing_basis' => PricingBasis::Package, 'fixed_nights' => 2, 'package_unit' => PackageUnit::PerRoom])->save();
    RatePlanInclusion::factory()->create(['property_id' => $property->id, 'rate_plan_id' => $ctx['ratePlan']->id, 'allocated_amount' => '50.00']);
    $unit = FrontDeskTestHelper::createOvernightUnit($property, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'],
        '2026-06-10', '2026-06-12', $ctx['room101'], status: UnitStatus::CheckedIn)['unit'];
    $unit->nights()->where('date', '2026-06-10')->update(['amount' => '10.00', 'base_amount' => '10.00']);
    $unit->nights()->where('date', '2026-06-11')->update(['amount' => '390.00', 'base_amount' => '390.00']);
    $closed = BusinessDate::factory()->for($property)->closed()->create(['date' => '2026-06-10']);
    $audit = NightAudit::factory()->completed()->for($property)->for($closed, 'businessDate')->create();
    $exception = NightAuditException::factory()->for($property)->for($audit, 'audit')->for($unit, 'unit')->create(['message' => 'discount_exceeds_room']);
    $url = '/p/'.$property->code.'/night-audit/exceptions/'.$exception->id.'/fix-price';

    return [$ctx, $unit, $exception, PropertyTestHelper::addStaff($property), $url];
}

test('the preview and the fix keep the stay total and cover every inclusion', function (): void {
    [$ctx, $unit, $exception, $actor, $url] = underPricedPackage();

    $this->actingAs($actor)->getJson('/p/'.$ctx['property']->code.'/night-audit')
        ->assertJsonPath('groups.0.entries.0.allowed_actions.2', 'fix-price');
    $this->postJson($url.'/preview')->assertOk()->assertJsonPath('total', '400.00')->assertJsonPath('nights.0.new_amount', '200.00');
    $this->postJson($url)->assertOk();

    expect($unit->nights()->orderBy('date')->pluck('amount')->all())->toBe(['200.00', '200.00'])
        ->and($exception->refresh()->resolved_at)->not->toBeNull();
    $this->postJson($url)->assertUnprocessable();
});

test('a package below its inclusions is refused and nothing changes', function (): void {
    [, $unit, $exception, $actor, $url] = underPricedPackage();
    $unit->nights()->update(['amount' => '10.00', 'base_amount' => '10.00']);

    $this->actingAs($actor)->postJson($url)->assertUnprocessable()->assertJsonPath('error.code', 'package_below_inclusions');

    expect($exception->refresh()->resolved_at)->toBeNull();
});

test('another property cannot fix the price', function (): void {
    [, , $exception] = underPricedPackage();
    $other = FrontDeskTestHelper::setupProperty('2026-06-11')['property'];

    $this->actingAs(PropertyTestHelper::addStaff($other))
        ->postJson('/p/'.$other->code.'/night-audit/exceptions/'.$exception->id.'/fix-price')->assertNotFound();
});

test('when the unpriced night cannot cover itself, the charged night is corrected', function (): void {
    [, $unit, , $actor, $url] = underPricedPackage();
    app(PostRoomCharges::class)($actor, $unit, CarbonImmutable::parse('2026-06-11'));

    $this->actingAs($actor)->postJson($url.'/preview')->assertJsonPath('whole_stay', true);
    $this->postJson($url)->assertOk();

    expect($unit->nights()->orderBy('date')->pluck('amount')->all())->toBe(['200.00', '200.00'])
        ->and((float) FolioLine::query()->where('property_id', $unit->property_id)->sum('amount'))->toBe(400.0);
});

test('a price set by hand is not moved without Change price', function (): void {
    [$ctx, $unit, , , $url] = underPricedPackage();
    $unit->nights()->where('date', '2026-06-11')->update(['override_amount' => '390.00']);
    $role = Role::query()->create(['name' => 'Desk', 'guard_name' => 'web', 'property_id' => $ctx['property']->id]);
    setPermissionsTeamId($ctx['property']->id);
    $role->givePermissionTo(PermissionEnum::NightAuditRun->value, PermissionEnum::ReservationsManage->value);

    $this->actingAs(PropertyTestHelper::addStaff($ctx['property'], $role));
    $this->postJson($url.'/preview')->assertJsonPath('can_apply', false);
    $this->postJson($url)->assertUnprocessable()->assertJsonPath('error.code', 'change_price_required');

    expect($unit->nights()->where('date', '2026-06-11')->value('amount'))->toBe('390.00');
});
