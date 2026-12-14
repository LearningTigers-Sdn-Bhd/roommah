<?php

declare(strict_types=1);

use App\Actions\Reservations\UpdateReservationCompany;
use App\Enums\Companies\CompanyAccess;
use App\Exceptions\ActionRefused;
use App\Models\Companies\Company;
use App\Models\Rates\RatePlan;
use Tests\Support\CityLedgerTestHelper;
use Tests\Support\FrontDeskTestHelper;

beforeEach(function (): void {
    $setup = FrontDeskTestHelper::setupProperty();
    $this->property = $setup['property'];
    $this->owner = CityLedgerTestHelper::owner($this->property);
    $this->setup = $setup;
});

test('a company rate is never offered to the public', function (): void {
    $plan = $this->setup['ratePlan'];
    $plan->forceFill(['bookable_online' => true])->save();

    expect(RatePlan::query()->bookableOnline()->whereKey($plan->id)->exists())->toBeTrue();

    $plan->update(['company_access' => CompanyAccess::All]);

    expect(RatePlan::query()->bookableOnline()->whereKey($plan->id)->exists())->toBeFalse();
});

test('a staff quote refuses a company rate when no company may use it', function (): void {
    $this->setup['ratePlan']->update(['company_access' => CompanyAccess::All, 'company_at_desk' => true]);

    $this->actingAs($this->owner)
        ->postJson(route('reservations.quote', ['property' => $this->property->code]), [
            'room_type_id' => $this->setup['roomType']->id,
            'rate_plan_id' => $this->setup['ratePlan']->id,
            'arrival_date' => '2026-10-20',
            'departure_date' => '2026-10-22',
            'adults' => 2,
        ])
        ->assertOk()
        ->assertJsonPath('lineTotal', '0.00')
        ->assertJsonStructure(['errors' => ['rate_plan_id']]);
});

test('clearing a company is refused while a unit uses a rate only companies can book', function (): void {
    $company = CityLedgerTestHelper::company($this->property);
    $unit = FrontDeskTestHelper::createOvernightUnit(
        $this->property,
        $this->setup['roomType'],
        $this->setup['ratePlan'],
        $this->setup['source'],
        '2026-06-10',
        '2026-06-12',
        $this->setup['room101'],
    );
    $unit['reservation']->update(['company_id' => $company->id]);
    $this->setup['ratePlan']->update(['company_access' => CompanyAccess::All]);

    expect(fn () => app(UpdateReservationCompany::class)($this->owner, $unit['reservation']->refresh(), null))
        ->toThrow(ActionRefused::class, 'Units use plans only the old company can book.');
});

test('malformed list filters are a validation error, not a server error', function (): void {
    $this->actingAs($this->owner)
        ->getJson(route('finance.city-ledger.companies.index', ['property' => $this->property->code, 'search' => ['a']]))
        ->assertUnprocessable();
});

test('bulk add saves billing details and the cancel cut-off', function (): void {
    $this->actingAs($this->owner)
        ->post(route('finance.city-ledger.companies.bulk.store', ['property' => $this->property->code]), [
            'rows' => [[
                'name' => 'Borneo Travel',
                'type' => 'travel_agent',
                'direct_bill_enabled' => true,
                'brn' => '201901000001',
                'billing_country_code' => 'my',
                'portal_cancel_cutoff_days' => 7,
            ]],
        ])
        ->assertSessionHasNoErrors();

    $company = Company::query()->where('property_id', $this->property->id)->where('name', 'Borneo Travel')->firstOrFail();

    expect($company->brn)->toBe('201901000001')
        ->and($company->billing_country_code)->toBe('MY')
        ->and($company->portal_cancel_cutoff_days)->toBe(7);
});
