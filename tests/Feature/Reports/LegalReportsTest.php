<?php

declare(strict_types=1);

use App\Data\Reports\ReportFilters;
use App\Enums\Catalogues\TaxRateType;
use App\Enums\Guests\IdentityDocumentType;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitDayUse;
use App\Models\Reservations\UnitGuest;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\RoomType;
use App\Models\Staff\Role;
use App\Services\Reports\NonNationalGuestsReport;
use App\Services\Reports\PoliceReport;
use App\Services\Reports\TourismTaxByUnitReport;
use Carbon\CarbonImmutable;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-10 12:00', 'Asia/Kuala_Lumpur'));
});

function legalFilters(string $from = '2026-06-10', string $to = '2026-06-10'): ReportFilters
{
    return new ReportFilters(from: $from, to: $to);
}

/** @return array{property: Property, unit: ReservationUnit, guest: Guest} */
function legalContext(string $nationality = 'SG'): array
{
    $context = FrontDeskTestHelper::setupProperty('2026-06-10');
    $unit = FrontDeskTestHelper::createOvernightUnit(
        property: $context['property'],
        roomType: $context['roomType'],
        ratePlan: $context['ratePlan'],
        source: $context['source'],
        arrival: '2026-06-09',
        departure: '2026-06-11',
        room: $context['room101'],
        status: UnitStatus::CheckedIn,
        nationality: $nationality,
    );

    return ['property' => $context['property'], 'unit' => $unit['unit'], 'guest' => $unit['guest']];
}

test('the legal reports need the document permission on top of reports.view', function (): void {
    $context = legalContext();
    $manager = PropertyTestHelper::addStaff($context['property'], DefaultRoleEnum::Finance);

    $role = Role::query()->where('property_id', $context['property']->id)->where('default_role', 'finance')->firstOrFail();
    expect($role->permissions->pluck('name')->all())->toContain(PermissionEnum::ReportsView->value)
        ->and($role->permissions->pluck('name')->all())->not->toContain(PermissionEnum::GuestsViewDocuments->value);

    foreach (['police-report', 'non-national-guests', 'tourism-tax-by-unit'] as $report) {
        $this->actingAs($manager)->get(route('reports.show', ['property' => $context['property']->code, 'report' => $report]).'?from=2026-06-10&to=2026-06-10')
            ->assertForbidden();
    }

    $owner = PropertyTestHelper::addStaff($context['property'], DefaultRoleEnum::Owner);
    $this->actingAs($owner)->get(route('reports.show', ['property' => $context['property']->code, 'report' => 'police-report']).'?from=2026-06-10&to=2026-06-10')
        ->assertOk();
});

test('the police report lists every guest of every nationality with a masked ID', function (): void {
    $context = legalContext('SG');
    $second = Guest::factory()->for($context['property'])->create(['full_name' => 'Local Guest', 'nationality_code' => 'MY']);
    UnitGuest::factory()->create([
        'reservation_unit_id' => $context['unit']->id,
        'guest_id' => $second->id,
        'is_primary' => false,
    ]);
    GuestIdentityDocument::factory()->for($context['guest'])->create(['type' => IdentityDocumentType::Passport, 'number' => 'E1234567']);

    $rows = app(PoliceReport::class)->rows($context['property'], legalFilters());

    expect($rows)->toHaveCount(2)
        ->and(collect($rows)->map(static fn ($row): string => $row->values()['guest'])->all())->toContain('Local Guest')
        ->and(collect($rows)->firstWhere('key', $context['unit']->id.':'.$context['guest']->id)->values()['id_number'])->toBe('•••• 4567');
});

test('the police report lists the booker when a unit has no attached guest', function (): void {
    $context = legalContext();
    $context['unit']->guests()->delete();

    $rows = app(PoliceReport::class)->rows($context['property'], legalFilters());

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->values()['guest'])->toBe($context['unit']->reservation->booker->full_name);
});

test('a unit of another property never appears in a legal report', function (): void {
    $first = legalContext();
    $second = legalContext();

    expect(app(PoliceReport::class)->rows($second['property'], legalFilters()))->toHaveCount(1);

    $rows = app(PoliceReport::class)->rows($first['property'], legalFilters());

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->values()['guest'])->toBe($first['guest']->full_name);
});

test('a local guest is left out of the non-national guests report', function (): void {
    $local = legalContext('MY');

    expect(app(NonNationalGuestsReport::class)->rows($local['property'], legalFilters()))->toBe([]);
});

test('a foreign unit lists its nationality and notes the units without one', function (): void {
    $context = legalContext('SG');
    $missing = FrontDeskTestHelper::createOvernightUnit(
        property: $context['property'],
        roomType: RoomType::query()->where('property_id', $context['property']->id)->firstOrFail(),
        ratePlan: RatePlan::query()->where('property_id', $context['property']->id)->firstOrFail(),
        source: BookingSource::query()->where('property_id', $context['property']->id)->firstOrFail(),
        arrival: '2026-06-09',
        departure: '2026-06-11',
        status: UnitStatus::CheckedIn,
        nationality: null,
    );

    $rows = app(NonNationalGuestsReport::class)->rows($context['property'], legalFilters());
    $note = app(NonNationalGuestsReport::class)->note($context['property'], legalFilters());

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->values()['nationality'])->toBe('Singapore')
        ->and($note)->toContain('no nationality')
        ->and($missing['unit']->property_id)->toBe($context['property']->id);
});

test('a day-use unit is listed on its date with no nights', function (): void {
    $context = legalContext('SG');
    $unit = $context['unit'];
    $unit->forceFill([
        'stay_type' => StayType::DayUse,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-10',
        'status' => UnitStatus::CheckedIn,
        'checked_in_at' => now(),
    ])->save();
    $unit->nights()->delete();
    UnitDayUse::factory()->for($unit)->create(['date' => '2026-06-10', 'starts_at' => '10:00', 'ends_at' => '14:00', 'hours' => 4, 'amount' => '80.00']);

    $rows = app(NonNationalGuestsReport::class)->rows($context['property'], legalFilters());

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->values()['nights'])->toBe(0);
});

test('the tourism tax is attributed to the unit of its charge and follows a reversal', function (): void {
    $context = legalContext('SG');
    $tax = Tax::factory()->for($context['property'])->create([
        'name' => 'Tourism tax legal',
        'code' => 'TTX9',
        'rate_type' => TaxRateType::Flat,
        'rate' => '10.00',
        'foreign_guests_only' => true,
    ]);
    $folio = Folio::factory()->for($context['property'])->create(['reservation_id' => $context['unit']->reservation_id]);
    $night = UnitNight::query()->where('reservation_unit_id', $context['unit']->id)->firstOrFail();
    $charge = FolioLine::factory()->for($folio)->create([
        'property_id' => $context['property']->id,
        'kind' => 'charge',
        'amount' => '200.00',
        'unit_amount' => '200.00',
        'posting_date' => '2026-06-10',
        'service_date' => '2026-06-10',
        'source_type' => 'unit_night',
        'source_id' => $night->id,
        'transaction_code_id' => TransactionCode::query()->where('property_id', $context['property']->id)->where('code', 'ROOM')->value('id'),
    ]);
    $taxLine = FolioLine::factory()->for($folio)->create([
        'property_id' => $context['property']->id,
        'kind' => 'tax',
        'amount' => '10.00',
        'unit_amount' => '10.00',
        'posting_date' => '2026-06-10',
        'service_date' => '2026-06-10',
        'parent_line_id' => $charge->id,
        'transaction_code_id' => $tax->transaction_code_id,
    ]);

    $rows = app(TourismTaxByUnitReport::class)->rows($context['property'], legalFilters());
    expect($rows)->toHaveCount(1)
        ->and($rows[0]->values()['tourism_tax'])->toBe('10.00');

    $rows = app(NonNationalGuestsReport::class)->rows($context['property'], legalFilters());
    expect($rows[0]->values()['tourism_tax'])->toBe('10.00');

    FolioLine::factory()->for($folio)->create([
        'property_id' => $context['property']->id,
        'kind' => 'tax',
        'amount' => '-10.00',
        'unit_amount' => '-10.00',
        'posting_date' => '2026-06-10',
        'service_date' => '2026-06-10',
        'parent_line_id' => $charge->id,
        'reversal_of_id' => $taxLine->id,
        'transaction_code_id' => $tax->transaction_code_id,
    ]);

    $rows = app(TourismTaxByUnitReport::class)->rows($context['property'], legalFilters());
    expect($rows)->toBe([]);
});

test('a legal export is logged without the identity number', function (): void {
    $context = legalContext('SG');
    GuestIdentityDocument::factory()->for($context['guest'])->create(['type' => IdentityDocumentType::Passport, 'number' => 'E1234567']);
    $user = PropertyTestHelper::addStaff($context['property'], DefaultRoleEnum::Owner);

    $this->actingAs($user)->post(route('reports.spreadsheet', ['property' => $context['property']->code, 'report' => 'police-report']), [
        'from' => '2026-06-10',
        'to' => '2026-06-10',
        'format' => 'csv',
    ])->assertOk();

    $entry = DB::table('activity_log')->where('event', 'report.exported_identity_numbers')->latest('id')->first();

    expect($entry)->not->toBeNull()
        ->and($entry->property_id)->toBe($context['property']->id);

    $properties = (string) $entry->properties;

    expect($properties)->not->toContain('E1234567')
        ->and($properties)->not->toContain('4567')
        ->and($properties)->toContain('police-report');
});

test('a legal spreadsheet protects formula text in a guest name', function (): void {
    $context = legalContext('SG');
    $context['guest']->update(['full_name' => '=cmd|calc']);
    $user = PropertyTestHelper::addStaff($context['property'], DefaultRoleEnum::Owner);

    $response = $this->actingAs($user)->post(route('reports.spreadsheet', ['property' => $context['property']->code, 'report' => 'police-report']), [
        'from' => '2026-06-10',
        'to' => '2026-06-10',
        'format' => 'csv',
    ]);

    $response->assertOk();
    expect($response->streamedContent())->toContain("'=cmd|calc");
});
