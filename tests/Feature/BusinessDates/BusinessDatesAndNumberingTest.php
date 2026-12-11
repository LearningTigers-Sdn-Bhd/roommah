<?php

declare(strict_types=1);

use App\Actions\BusinessDates\GenerateDocumentPrefix;
use App\Actions\BusinessDates\OpenBusinessDate;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\BusinessDates\DocumentType;
use App\Enums\Property\PropertyStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Exceptions\ActionRefused;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\FirstBusinessDate;
use App\Services\BusinessDates\NextDocumentNumber;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\PropertyTestHelper;

test('admin go-live requires admin gate and 2FA and opens first business date in property time zone', function () {
    config()->set('platform.require_admin_2fa', true);
    $nonAdmin = User::factory()->create();
    $adminNo2fa = User::factory()->admin()->create();
    $admin = User::factory()->admin()->withTwoFactor()->create();

    // Freeze at 2026-10-14 20:00:00 UTC -> 2026-10-15 in Asia/Kuala_Lumpur (+08), 2026-10-14 in Pacific/Honolulu (-10).
    $this->travelTo(CarbonImmutable::parse('2026-10-14 20:00:00', 'UTC'));

    $klProperty = PropertyTestHelper::createProperty(live: false);
    $klProperty->settings()->update(['time_zone' => 'Asia/Kuala_Lumpur']);

    $honoluluProperty = PropertyTestHelper::createProperty(live: false);
    $honoluluProperty->settings()->update(['time_zone' => 'Pacific/Honolulu']);

    $this->actingAs($nonAdmin)->post(route('admin.properties.go-live', $klProperty))->assertNotFound();

    // A property without an Owner cannot go live: nobody could run it.
    $this->actingAs($admin)
        ->postJson(route('admin.properties.go-live', $klProperty))
        ->assertStatus(422);
    expect($klProperty->refresh()->status)->toBe(PropertyStatus::Onboarding);

    PropertyTestHelper::addStaff($klProperty);
    PropertyTestHelper::addStaff($honoluluProperty);

    $this->actingAs($adminNo2fa)->postJson(route('admin.properties.go-live', $klProperty))->assertForbidden();

    $this->actingAs($admin)
        ->post(route('admin.properties.go-live', $klProperty))
        ->assertRedirect(route('admin.properties.show', $klProperty));

    $this->actingAs($admin)
        ->post(route('admin.properties.go-live', $honoluluProperty))
        ->assertRedirect(route('admin.properties.show', $honoluluProperty));

    expect($klProperty->refresh()->status)->toBe(PropertyStatus::Live)
        ->and($klProperty->went_live_at)->not->toBeNull()
        ->and(app(CurrentBusinessDate::class)->date($klProperty)?->toDateString())->toBe('2026-10-15')
        ->and(app(FirstBusinessDate::class)->date($klProperty)?->toDateString())->toBe('2026-10-15')
        ->and(app(CurrentBusinessDate::class)->date($honoluluProperty)?->toDateString())->toBe('2026-10-14');

    // Calling go-live again is refused.
    $this->actingAs($admin)
        ->postJson(route('admin.properties.go-live', $klProperty))
        ->assertStatus(422);
});

test('database enforces at most one Open or Auditing business date per property', function () {
    $property = PropertyTestHelper::createProperty(live: true);

    app(OpenBusinessDate::class)($property, CarbonImmutable::parse('2026-10-14'));

    // Second OpenBusinessDate call is refused by Action.
    expect(fn () => app(OpenBusinessDate::class)($property, CarbonImmutable::parse('2026-10-15')))
        ->toThrow(ActionRefused::class);

    // Direct insert of a second Open date fails the PostgreSQL partial unique index.
    expect(fn () => DB::transaction(fn () => BusinessDate::query()->create([
        'property_id' => $property->id,
        'date' => '2026-10-15',
        'status' => BusinessDateStatus::Open,
        'opened_at' => now(),
    ])))->toThrow(QueryException::class);

    // Direct insert of an Auditing date while an Open date exists also fails the partial unique index.
    expect(fn () => DB::transaction(fn () => BusinessDate::query()->create([
        'property_id' => $property->id,
        'date' => '2026-10-16',
        'status' => BusinessDateStatus::Auditing,
        'opened_at' => now(),
    ])))->toThrow(QueryException::class);

    // Closed historical date alongside an Open date is allowed.
    $closed = BusinessDate::query()->create([
        'property_id' => $property->id,
        'date' => '2026-10-13',
        'status' => BusinessDateStatus::Closed,
        'opened_at' => now()->subDay(),
        'closed_at' => now()->subHours(2),
    ]);

    expect($closed->status)->toBe(BusinessDateStatus::Closed)
        ->and(app(FirstBusinessDate::class)->date($property)?->toDateString())->toBe('2026-10-13')
        ->and(app(CurrentBusinessDate::class)->date($property)?->toDateString())->toBe('2026-10-14');
});

test('staff business-date endpoint scopes by property and returns current business date', function () {
    $propertyA = PropertyTestHelper::createProperty(live: false);
    $propertyB = PropertyTestHelper::createProperty(live: false);
    $ownerA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);

    // Another property -> 404.
    $this->actingAs($ownerA)->getJson(route('property.business-date.show', $propertyB))->assertNotFound();

    // Before go-live -> empty/null.
    $this->actingAs($ownerA)
        ->getJson(route('property.business-date.show', $propertyA))
        ->assertOk()
        ->assertExactJson([]);

    app(OpenBusinessDate::class)($propertyA, CarbonImmutable::parse('2026-10-14'));

    $this->actingAs($ownerA)
        ->getJson(route('property.business-date.show', $propertyA))
        ->assertOk()
        ->assertJsonPath('date', '2026-10-14')
        ->assertJsonPath('status', BusinessDateStatus::Open->value);
});

test('document prefixes are unique, recorded in history, and document numbers increment in order under transaction', function () {
    $property1 = Property::factory()->create(['name' => 'Grand River Hotel']);
    $property2 = Property::factory()->create(['name' => 'Green Rock Hostel']);
    $symbolsProperty = Property::factory()->create(['name' => '12345 !!!']);

    $prefix1 = app(GenerateDocumentPrefix::class)($property1);
    $prefix2 = app(GenerateDocumentPrefix::class)($property2);
    $prefixSymbols = app(GenerateDocumentPrefix::class)($symbolsProperty);

    expect($prefix1)->toBe('GRH')
        ->and($prefix2)->toBe('GRH2')
        ->and($prefixSymbols)->toBe('RMH');

    app(OpenBusinessDate::class)($property1, CarbonImmutable::parse('2026-12-31'));

    $next = app(NextDocumentNumber::class);
    $first = $next($property1, DocumentType::Receipt);
    $second = $next($property1, DocumentType::Receipt);
    $invoice = $next($property1, DocumentType::Invoice);

    expect($first->number)->toBe(1)
        ->and($first->year)->toBe(2026)
        ->and($first->reference)->toBe('GRH-26500001')
        ->and($second->number)->toBe(2)
        ->and($second->reference)->toBe('GRH-26500002')
        ->and($invoice->number)->toBe(1)
        ->and($invoice->reference)->toBe('GRH-26700001');

    // A rolled-back caller transaction gives its sequence number back.
    try {
        DB::transaction(function () use ($next, $property1): void {
            $rolledBack = $next($property1, DocumentType::Receipt);
            expect($rolledBack->number)->toBe(3);

            throw new RuntimeException('abort');
        });
    } catch (RuntimeException) {
        // Expected rollback.
    }

    $afterRollback = $next($property1, DocumentType::Receipt);
    expect($afterRollback->number)->toBe(3)
        ->and($afterRollback->reference)->toBe('GRH-26500003');
});

test('document numbers use the business date year, not the calendar year', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    app(OpenBusinessDate::class)($property, CarbonImmutable::parse('2026-12-31'));
    $this->travelTo(CarbonImmutable::parse('2027-01-01 03:00:00', 'Asia/Kuala_Lumpur'));

    expect(app(NextDocumentNumber::class)($property, DocumentType::Receipt)->year)->toBe(2026);
});
