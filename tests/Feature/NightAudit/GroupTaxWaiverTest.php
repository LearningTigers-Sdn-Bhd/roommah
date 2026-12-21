<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Catalogues\Tax;
use App\Models\Reservations\ReservationUnitTaxWaiver;
use Carbon\CarbonImmutable;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

function groupWaiver(): array
{
    test()->travelTo(CarbonImmutable::parse('2026-06-10 14:00', 'Asia/Kuala_Lumpur'));
    $ctx = FrontDeskTestHelper::setupProperty();
    $stay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12');
    $tax = Tax::factory()->create(['property_id' => $ctx['property']->id, 'can_be_waived' => true, 'foreign_guests_only' => false]);
    $url = '/p/'.$ctx['property']->code.'/reservations/'.$stay['reservation']->id.'/tax-waivers';
    $body = ['unit_ids' => [$stay['unit']->id], 'tax_id' => $tax->id, 'reason' => 'guest_receipt', 'reference' => 'R-1'];

    return [$ctx, $url, $body];
}

test('a tax is waived once on the chosen units, and a repeat changes nothing', function (): void {
    [$ctx, $url, $body] = groupWaiver();
    $this->actingAs(PropertyTestHelper::addStaff($ctx['property']));

    $this->post($url, $body)->assertSessionHasNoErrors();
    $this->post($url, $body)->assertSessionHasNoErrors();

    expect(ReservationUnitTaxWaiver::query()->count())->toBe(1);
});

test('a unit of another booking is refused', function (): void {
    [$ctx, $url, $body] = groupWaiver();
    $other = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-12');

    $this->actingAs(PropertyTestHelper::addStaff($ctx['property']))
        ->postJson($url, [...$body, 'unit_ids' => [$other['unit']->id]])->assertJsonValidationErrors('unit_ids.0');
});

test('it needs the waive tax permission', function (): void {
    [$ctx, $url, $body] = groupWaiver();

    $this->actingAs(PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Housekeeping))->post($url, $body)->assertForbidden();
});
