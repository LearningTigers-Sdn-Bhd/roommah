<?php

declare(strict_types=1);

use App\Actions\Rates\AddRatePlanCompanies;
use App\Actions\Rates\SetRatePlanCompanyAccess;
use App\Enums\Companies\CompanyAccess;
use App\Enums\Rates\PricingBasis;
use App\Exceptions\ActionRefused;
use App\Models\Rates\RatePlan;
use App\Services\Rates\CompanyRateAccess;
use App\Services\Rates\CompanyRatePlans;
use Tests\Support\CityLedgerTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->property = PropertyTestHelper::createProperty(live: true);
    $this->owner = CityLedgerTestHelper::owner($this->property);
    $this->company = CityLedgerTestHelper::company($this->property, ['market' => 'local']);
    $this->plan = RatePlan::factory()->for($this->property)->create([
        'name' => 'Corporate',
        'pricing_basis' => PricingBasis::PerRoom,
    ]);
});

test('a plan open to everyone is usable by any booking, a company plan only with a company', function (): void {
    $access = app(CompanyRateAccess::class);

    expect($access->deskAllows($this->plan, null))->toBeTrue();

    $this->plan->update(['company_access' => CompanyAccess::All, 'company_at_desk' => true]);

    expect($access->deskAllows($this->plan->refresh(), null))->toBeFalse()
        ->and($access->deskAllows($this->plan, $this->company->id))->toBeTrue();

    $this->plan->update(['company_at_desk' => false, 'company_in_portal' => true]);

    expect($access->deskAllows($this->plan->refresh(), $this->company->id))->toBeFalse();
});

test('a selected plan only serves the listed company at the desk', function (): void {
    $this->plan->update(['company_access' => CompanyAccess::Selected]);
    app(AddRatePlanCompanies::class)($this->owner, $this->plan->refresh(), [$this->company->id], true, false);

    $other = CityLedgerTestHelper::company($this->property, ['name' => 'Other Co']);
    $access = app(CompanyRateAccess::class);

    expect($access->deskAllows($this->plan->refresh(), $this->company->id))->toBeTrue()
        ->and($access->deskAllows($this->plan, $other->id))->toBeFalse()
        ->and($access->portalAllows($this->plan, $other))->toBeFalse();
});

test('the company rates tab lists all-company and listed plans only', function (): void {
    $all = RatePlan::factory()->for($this->property)->create([
        'name' => 'All company',
        'company_access' => CompanyAccess::All,
        'company_at_desk' => true,
        'company_in_portal' => true,
    ]);
    $selected = RatePlan::factory()->for($this->property)->create([
        'name' => 'Selected',
        'company_access' => CompanyAccess::Selected,
    ]);
    app(AddRatePlanCompanies::class)($this->owner, $selected->refresh(), [$this->company->id]);
    RatePlan::factory()->for($this->property)->create(['name' => 'Public']);

    $rates = app(CompanyRatePlans::class)->forCompany($this->company);

    expect(array_column($rates, 'name'))->toEqualCanonicalizing(['All company', 'Selected']);
});

test('only a derived plan can be limited to selected companies', function (): void {
    expect(fn () => app(SetRatePlanCompanyAccess::class)(
        $this->owner,
        $this->plan,
        CompanyAccess::Selected,
    ))->toThrow(ActionRefused::class);
});
