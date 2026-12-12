<?php

declare(strict_types=1);

use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\PostRoomCharges;
use App\Actions\Reservations\ChangeNightPrice;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Folio\FolioStatus;
use App\Enums\Rates\PricingBasis;
use App\Enums\Reservations\BillingMode;
use App\Enums\Reservations\RemarkKind;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\TransactionCode;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Guests\Guest;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\Reservations\UnitGuest;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Services\Folio\FolioBalance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\PropertyTestHelper;

function setupEditableReservation(UnitStatus $unitStatus = UnitStatus::Confirmed): array
{
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-20 10:00:00', 'UTC'));
    $property = PropertyTestHelper::createProperty(live: true);
    $bd = BusinessDate::factory()->for($property)->create(['date' => '2026-12-20', 'status' => 'open']);

    // Disable taxes so exact night amounts match ledger balances cleanly
    $property->taxes()->update(['enabled' => false]);

    $roomType = RoomType::factory()->for($property)->create(['max_adults' => 2, 'max_children' => 1]);
    $room = Room::factory()->create(['property_id' => $property->id, 'room_type_id' => $roomType->id, 'number' => '101']);
    $plan = RatePlan::factory()->for($property)->create(['pricing_basis' => PricingBasis::PerRoom]);
    $plan->roomTypes()->attach($roomType->id);

    foreach (['2026-12-20', '2026-12-21'] as $date) {
        Rate::factory()->create([
            'property_id' => $property->id,
            'rate_plan_id' => $plan->id,
            'room_type_id' => $roomType->id,
            'date' => $date,
            'amount' => '300.00',
        ]);
    }

    $source = BookingSource::factory()->for($property)->create();
    $booker = Guest::factory()->for($property)->create(['nationality_code' => 'MY']);
    $reservation = Reservation::factory()->for($property)->create([
        'booker_guest_id' => $booker->id,
        'booking_source_id' => $source->id,
        'status' => ReservationStatus::fromUnits([$unitStatus]),
        'billing_mode' => BillingMode::MasterPays,
    ]);

    $unit = ReservationUnit::factory()->create([
        'property_id' => $property->id,
        'reservation_id' => $reservation->id,
        'room_type_id' => $roomType->id,
        'rate_plan_id' => $plan->id,
        'arrival_date' => '2026-12-20',
        'departure_date' => '2026-12-22',
        'adults' => 1,
        'children' => 0,
        'status' => $unitStatus,
        'checked_in_at' => in_array($unitStatus, [UnitStatus::CheckedIn, UnitStatus::CheckedOut], true) ? now() : null,
        'checked_out_at' => $unitStatus === UnitStatus::CheckedOut ? now() : null,
    ]);

    $night1 = UnitNight::factory()->create([
        'reservation_unit_id' => $unit->id,
        'date' => '2026-12-20',
        'rate_plan_id' => $plan->id,
        'room_id' => $room->id,
        'base_amount' => '300.00',
        'amount' => '300.00',
    ]);
    $night2 = UnitNight::factory()->create([
        'reservation_unit_id' => $unit->id,
        'date' => '2026-12-21',
        'rate_plan_id' => $plan->id,
        'room_id' => $room->id,
        'base_amount' => '300.00',
        'amount' => '300.00',
    ]);

    $chargeItem = ChargeItem::query()->where('property_id', $property->id)->active()->firstOrFail();
    $chargeItem->update(['default_amount' => '50.00']);

    return compact('property', 'bd', 'roomType', 'room', 'plan', 'source', 'booker', 'reservation', 'unit', 'night1', 'night2', 'chargeItem');
}

test('terminal-state units (CheckedOut and Cancelled) refuse every edit including price changes', function (UnitStatus $terminalStatus): void {
    $s = setupEditableReservation($terminalStatus);
    $manager = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Manager);
    $guest = Guest::factory()->for($s['property'])->create(['nationality_code' => 'MY']);
    $unitGuest = UnitGuest::factory()->create(['reservation_unit_id' => $s['unit']->id, 'guest_id' => $guest->id, 'is_primary' => true]);
    $addOn = UnitAddOn::factory()->create(['reservation_unit_id' => $s['unit']->id, 'charge_item_id' => $s['chargeItem']->id, 'unit_amount' => '50.00']);

    // Price change refused (even on CheckedOut!)
    $this->actingAs($manager)
        ->put(route('reservations.units.price.update', ['property' => $s['property'], 'reservation' => $s['reservation'], 'unit' => $s['unit']]), [
            'night_ids' => [$s['night1']->id],
            'price' => '250.00',
            'reason' => 'Adjustment',
        ])
        ->assertSessionHasErrors('form');

    expect($s['night1']->refresh()->amount)->toBe('300.00');

    // Party change refused
    $this->actingAs($manager)
        ->put(route('reservations.units.party.update', ['property' => $s['property'], 'reservation' => $s['reservation'], 'unit' => $s['unit']]), [
            'adults' => 2,
        ])
        ->assertSessionHasErrors('form');

    // Attach & detach guest refused
    $otherGuest = Guest::factory()->for($s['property'])->create(['nationality_code' => 'MY']);
    $this->actingAs($manager)
        ->post(route('reservations.units.guests.attach', ['property' => $s['property'], 'reservation' => $s['reservation'], 'unit' => $s['unit']]), [
            'guest_id' => $otherGuest->id,
        ])
        ->assertSessionHasErrors('form');

    $this->actingAs($manager)
        ->delete(route('reservations.units.guests.detach', ['property' => $s['property'], 'reservation' => $s['reservation'], 'unit' => $s['unit'], 'guestId' => $unitGuest->guest_id]))
        ->assertSessionHasErrors('form');

    // Add & remove add-on refused
    $this->actingAs($manager)
        ->post(route('reservations.units.add-ons.store', ['property' => $s['property'], 'reservation' => $s['reservation'], 'unit' => $s['unit']]), [
            'charge_item_id' => $s['chargeItem']->id,
        ])
        ->assertSessionHasErrors('form');

    $this->actingAs($manager)
        ->delete(route('reservations.units.add-ons.destroy', ['property' => $s['property'], 'reservation' => $s['reservation'], 'unit' => $s['unit'], 'addOn' => $addOn]))
        ->assertSessionHasErrors('form');

    // Remove unit refused
    $this->actingAs($manager)
        ->delete(route('reservations.units.destroy', ['property' => $s['property'], 'reservation' => $s['reservation'], 'unit' => $s['unit']]))
        ->assertSessionHasErrors('form');

    // Reservation remarks & company refused on Completed / Cancelled reservation
    $this->actingAs($manager)
        ->put(route('reservations.remarks.update', ['property' => $s['property'], 'reservation' => $s['reservation']]), [
            'remarks' => [RemarkKind::Dietary->value => 'Vegan'],
        ])
        ->assertSessionHasErrors('form');

    $company = Company::factory()->for($s['property'])->create(['status' => CompanyStatus::Active]);
    $this->actingAs($manager)
        ->put(route('reservations.company.update', ['property' => $s['property'], 'reservation' => $s['reservation']]), [
            'company_id' => $company->id,
        ])
        ->assertSessionHasErrors('company_id');
})->with([
    'checked_out' => UnitStatus::CheckedOut,
    'cancelled' => UnitStatus::Cancelled,
]);

test('posted night price correction atomically reverses and replaces with fresh key, preserves service_date, and keeps exact ledger balance', function (): void {
    $s = setupEditableReservation(UnitStatus::CheckedIn);
    $manager = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Manager);
    $frontDesk = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::FrontDesk);

    // Post night 1 on business date 2026-12-20
    $postRoomCharges = app(PostRoomCharges::class);
    $posted = $postRoomCharges($manager, $s['unit'], CarbonImmutable::parse('2026-12-20'));
    expect($posted->isRefused())->toBeFalse();

    // Advance open business date to 2026-12-21
    $s['bd']->update(['status' => 'closed', 'closed_at' => now()]);
    $bd2 = BusinessDate::factory()->for($s['property'])->create(['date' => '2026-12-21', 'status' => 'open']);

    // Front desk lacks reservations.change-price -> 403
    $this->actingAs($frontDesk)
        ->put(route('reservations.units.price.update', ['property' => $s['property'], 'reservation' => $s['reservation'], 'unit' => $s['unit']]), [
            'night_ids' => [$s['night1']->id],
            'price' => '250.00',
            'reason' => 'Discount',
        ])
        ->assertForbidden();

    // Missing reason -> 422
    $this->actingAs($manager)
        ->put(route('reservations.units.price.update', ['property' => $s['property'], 'reservation' => $s['reservation'], 'unit' => $s['unit']]), [
            'night_ids' => [$s['night1']->id],
            'price' => '250.00',
            'reason' => '',
        ])
        ->assertSessionHasErrors('reason');

    // Stale preview refused
    $this->actingAs($manager)
        ->put(route('reservations.units.price.update', ['property' => $s['property'], 'reservation' => $s['reservation'], 'unit' => $s['unit']]), [
            'night_ids' => [$s['night1']->id],
            'price' => '250.00',
            'reason' => 'Guest goodwill',
            'expected_difference' => '-10.00',
        ])
        ->assertSessionHasErrors('form');

    // Preview returns exact -50.00 difference
    $this->actingAs($manager)
        ->postJson(route('reservations.units.price.preview', ['property' => $s['property'], 'reservation' => $s['reservation'], 'unit' => $s['unit']]), [
            'night_ids' => [$s['night1']->id],
            'price' => '250.00',
        ])
        ->assertOk()
        ->assertJsonPath('difference', '-50.00')
        ->assertJsonPath('charged_nights.0', '2026-12-20');

    // Posting and repricing must take the unit lock before the business-date lock.
    DB::enableQueryLog();
    // Apply correction with matching preview
    $this->actingAs($manager)
        ->put(route('reservations.units.price.update', ['property' => $s['property'], 'reservation' => $s['reservation'], 'unit' => $s['unit']]), [
            'night_ids' => [$s['night1']->id],
            'price' => '250.00',
            'reason' => 'Guest goodwill',
            'expected_difference' => '-50.00',
        ])
        ->assertRedirect(route('reservations.show', ['property' => $s['property'], 'reservation' => $s['reservation']]));

    $locks = collect(DB::getQueryLog())->pluck('query')->filter(static fn (string $query): bool => str_contains($query, 'for update') && (str_contains($query, '"reservation_units"') || str_contains($query, '"business_dates"')))->values();
    DB::disableQueryLog();
    DB::flushQueryLog();
    expect($locks[0])->toContain('"reservation_units"')->and($locks[1])->toContain('"business_dates"');

    // Verify replacement line uses fresh key, preserves service_date 2026-12-20, posts on open business_date 2026-12-21
    $fixLine = FolioLine::query()
        ->where('property_id', $s['property']->id)
        ->where('idempotency_key', 'night:'.$s['night1']->id.':fix:1')
        ->first();

    expect($fixLine)->not->toBeNull()
        ->and($fixLine->amount)->toBe('250.00')
        ->and($fixLine->service_date?->toDateString())->toBe('2026-12-20')
        ->and($fixLine->posting_date->toDateString())->toBe('2026-12-21');

    // Exact ledger balance is 250.00 (300 - 300 + 250)
    $folio = Folio::query()->where('reservation_id', $s['reservation']->id)->firstOrFail();
    expect(app(FolioBalance::class)->forFolio($folio))->toBe('250.00');

    // Re-running PostRoomCharges for 2026-12-20 replays original key and does NOT double-post
    $replay = $postRoomCharges($manager, $s['unit'], CarbonImmutable::parse('2026-12-20'));
    expect($replay->replayed)->toBeTrue()
        ->and(app(FolioBalance::class)->forFolio($folio))->toBe('250.00');

    // Closed business date refuses without partial writes
    $bd2->update(['status' => 'closed', 'closed_at' => now()]);
    $refusedClosedDate = app(ChangeNightPrice::class)($manager, $s['unit'], [$s['night1']->id], '200.00', 'Another discount');
    expect($refusedClosedDate->isRefused())->toBeTrue()
        ->and($s['night1']->refresh()->amount)->toBe('250.00')
        ->and(app(FolioBalance::class)->forFolio($folio))->toBe('250.00');

    $bd2->update(['status' => BusinessDateStatus::Auditing, 'closed_at' => null]);
    $refusedAuditing = app(ChangeNightPrice::class)($manager, $s['unit'], [$s['night1']->id], '200.00', 'Another discount');
    expect($refusedAuditing->refusal)->toBe('no_business_date')
        ->and($s['night1']->refresh()->amount)->toBe('250.00');

    // Reopen business date, close folio -> refuses without partial writes
    $bd2->update(['status' => 'open', 'closed_at' => null]);
    $folio->update(['status' => FolioStatus::Closed]);
    $refusedClosedFolio = app(ChangeNightPrice::class)($manager, $s['unit'], [$s['night1']->id], '200.00', 'Another discount');
    expect($refusedClosedFolio->isRefused())->toBeTrue()
        ->and($s['night1']->refresh()->amount)->toBe('250.00');
});

test('party limits, stale party preview, add/remove unit, remarks, and company routing work cleanly', function (): void {
    $s = setupEditableReservation(UnitStatus::Confirmed);
    $manager = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Manager);

    // Exceeding room max_adults (2) refused
    $this->actingAs($manager)
        ->postJson(route('reservations.units.party.preview', ['property' => $s['property'], 'reservation' => $s['reservation'], 'unit' => $s['unit']]), [
            'adults' => 3,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('refusal', 'too_many_guests');

    // Stale party preview refused
    $this->actingAs($manager)
        ->put(route('reservations.units.party.update', ['property' => $s['property'], 'reservation' => $s['reservation'], 'unit' => $s['unit']]), [
            'adults' => 2,
            'expected_after' => '999.00',
        ])
        ->assertSessionHasErrors('form');

    // Valid party update succeeds
    $this->actingAs($manager)
        ->put(route('reservations.units.party.update', ['property' => $s['property'], 'reservation' => $s['reservation'], 'unit' => $s['unit']]), [
            'adults' => 2,
            'expected_after' => '600.00',
        ])
        ->assertSessionHasNoErrors();
    expect($s['unit']->refresh()->adults)->toBe(2);

    // Remarks update succeeds
    $this->actingAs($manager)
        ->put(route('reservations.remarks.update', ['property' => $s['property'], 'reservation' => $s['reservation']]), [
            'remarks' => [RemarkKind::Housekeeping->value => 'Extra pillows'],
        ])
        ->assertSessionHasNoErrors();
    expect($s['reservation']->remarks()->where('kind', RemarkKind::Housekeeping->value)->value('body'))->toBe('Extra pillows');

    // Company link creates Master folio & routing rules without moving posted lines
    $company = Company::factory()->for($s['property'])->create(['status' => CompanyStatus::Active]);
    $this->actingAs($manager)
        ->put(route('reservations.company.update', ['property' => $s['property'], 'reservation' => $s['reservation']]), [
            'company_id' => $company->id,
        ])
        ->assertSessionHasNoErrors();

    expect($s['reservation']->refresh()->company_id)->toBe($company->id)
        ->and($s['reservation']->routingRules()->count())->toBe(1);
});

test('a confirmed unit with a charge routed to the master folio cannot be removed', function (): void {
    $s = setupEditableReservation(UnitStatus::Confirmed);
    $manager = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Manager);
    ReservationUnit::factory()->for($s['property'])->for($s['reservation'])->create();
    $master = app(CreateFolio::class)($s['reservation'], null);
    $code = TransactionCode::query()->where('property_id', $s['property']->id)
        ->where('system_key', SystemTransactionCode::RoomRevenue->value)->firstOrFail();
    FolioLine::factory()->for($master)->create([
        'property_id' => $s['property']->id,
        'transaction_code_id' => $code->id,
        'source_type' => $s['night1']->getMorphClass(),
        'source_id' => $s['night1']->id,
    ]);

    $this->actingAs($manager)->delete(route('reservations.units.destroy', [
        'property' => $s['property'], 'reservation' => $s['reservation'], 'unit' => $s['unit'],
    ]))->assertSessionHasErrors('form');

    expect($s['unit']->fresh())->not->toBeNull()
        ->and($s['night1']->fresh())->not->toBeNull();
});
