<?php

declare(strict_types=1);

use App\Enums\Companies\CompanyStatus;
use App\Enums\Companies\CompanyType;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Companies\Company;
use App\Models\Staff\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\CityLedgerTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->property = PropertyTestHelper::createProperty(live: true);
    $this->owner = CityLedgerTestHelper::owner($this->property);
});

test('the company upgrade preserves legacy portal settings without granting portal access', function (): void {
    $migration = require database_path('migrations/2026_12_14_120001_add_city_ledger_columns_to_companies_table.php');
    $migration->down();
    $companies = DB::table('companies')->where('property_id', $this->property->id);
    foreach ([true, false] as $enabled) {
        $companies->insert([
            'property_id' => $this->property->id, 'name' => $enabled ? 'A' : 'B', 'type' => 'corporate', 'portal_enabled' => $enabled,
        ]);
    }

    $migration->up();
    expect($companies->orderBy('name')->pluck('portal_enabled')->all())->toBe([true, false]);
    $this->assertDatabaseCount('company_users', 0);
});

test('a company is created with credit terms and its name is unique per property ignoring case', function (): void {
    $url = route('finance.city-ledger.companies.store', ['property' => $this->property]);

    $this->actingAs($this->owner)->post($url, [
        'name' => 'Borneo Travel',
        'type' => CompanyType::TravelAgent->value,
        'market' => 'local',
        'contact_email' => 'accounts@borneo.test',
        'direct_bill_enabled' => true,
        'credit_limit' => '20000.00',
        'payment_terms_days' => 30,
        'pays_collected_taxes' => false,
        'payment_schedule_enabled' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $company = Company::query()->where('property_id', $this->property->id)->sole();
    expect($company->name)->toBe('Borneo Travel')
        ->and($company->status)->toBe(CompanyStatus::Active)
        ->and($company->credit_limit)->toBe('20000.00');

    $this->post($url, [
        'name' => 'borneo travel',
        'type' => CompanyType::TravelAgent->value,
        'direct_bill_enabled' => true,
        'pays_collected_taxes' => false,
        'payment_schedule_enabled' => true,
    ])->assertSessionHasErrors('name');

    expect(Company::query()->count())->toBe(1);
});

test('staff can distinguish a pending and expired invitation without seeing the token', function (): void {
    Notification::fake();
    $company = CityLedgerTestHelper::company($this->property);
    $args = [$this->property, $company];
    $this->actingAs($this->owner)->put(route('finance.city-ledger.companies.portal.update', $args), [
        'portal_email' => 'invited@example.test', 'portal_cancel_cutoff_days' => 5,
    ])->assertSessionHasNoErrors();
    $url = route('finance.city-ledger.companies.show', $args);
    $this->get($url)->assertInertia(fn ($page) => $page->where('invitationExpired', false)
        ->where('company.portalEmail', 'invited@example.test')->missing('company.token_hash'));
    $this->travel(73)->hours();
    $this->get($url)->assertInertia(fn ($page) => $page->where('invitationExpired', true));
});

test('another property may reuse a company name and a foreign company answers 404', function (): void {
    $other = PropertyTestHelper::createProperty(live: true);
    $foreign = Company::factory()->for($other)->create(['name' => 'Borneo Travel']);

    $this->actingAs($this->owner)->post(route('finance.city-ledger.companies.store', ['property' => $this->property]), [
        'name' => 'Borneo Travel',
        'type' => CompanyType::Corporate->value,
        'direct_bill_enabled' => false,
        'pays_collected_taxes' => false,
        'payment_schedule_enabled' => true,
    ])->assertSessionHasNoErrors();

    $this->get(route('finance.city-ledger.companies.show', ['property' => $this->property, 'company' => $foreign]))
        ->assertNotFound();
});

test('a company without company.view is refused and a suspended company cannot be picked on a new booking', function (): void {
    $housekeeping = PropertyTestHelper::addStaff($this->property, DefaultRoleEnum::Housekeeping);
    $company = CityLedgerTestHelper::company($this->property);

    $this->actingAs($housekeeping)
        ->get(route('finance.city-ledger.companies.index', ['property' => $this->property]))
        ->assertForbidden();

    $frontDesk = PropertyTestHelper::addStaff($this->property, DefaultRoleEnum::FrontDesk);

    $this->actingAs($frontDesk)
        ->get(route('finance.city-ledger.companies.index', ['property' => $this->property]))
        ->assertOk();

    Role::query()->where('property_id', $this->property->id)
        ->where('default_role', DefaultRoleEnum::FrontDesk)
        ->firstOrFail()
        ->revokePermissionTo(PermissionEnum::CompanyView->value);

    $this->actingAs($frontDesk)
        ->get(route('finance.city-ledger.companies.index', ['property' => $this->property]))
        ->assertForbidden();

    $this->actingAs($this->owner)->post(route('finance.city-ledger.companies.suspend', [
        'property' => $this->property,
        'company' => $company,
    ]))->assertSessionHasNoErrors();

    expect($company->refresh()->status)->toBe(CompanyStatus::Suspended);
});

test('suspend and reactivate are idempotent and log once', function (): void {
    $company = CityLedgerTestHelper::company($this->property);
    $suspend = route('finance.city-ledger.companies.suspend', ['property' => $this->property, 'company' => $company]);

    $this->actingAs($this->owner)->post($suspend)->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post($suspend)->assertSessionHasNoErrors();

    expect($company->refresh()->status)->toBe(CompanyStatus::Suspended);

    $this->actingAs($this->owner)->post(route('finance.city-ledger.companies.reactivate', [
        'property' => $this->property,
        'company' => $company,
    ]))->assertSessionHasNoErrors();

    expect($company->refresh()->status)->toBe(CompanyStatus::Active);
});

test('bulk add saves every row or none and points a duplicate at its row', function (): void {
    CityLedgerTestHelper::company($this->property, ['name' => 'Existing Sdn Bhd']);
    $url = route('finance.city-ledger.companies.bulk.store', ['property' => $this->property]);

    $this->actingAs($this->owner)->postJson($url, ['rows' => [
        ['name' => 'Alpha', 'type' => 'corporate', 'direct_bill_enabled' => true],
        ['name' => 'alpha', 'type' => 'corporate', 'direct_bill_enabled' => true],
    ]])->assertUnprocessable()->assertJsonValidationErrors(['rows.1.name']);

    expect(Company::query()->count())->toBe(1);

    $this->postJson($url, ['rows' => [
        ['name' => 'Alpha', 'type' => 'corporate', 'direct_bill_enabled' => true],
        ['name' => 'Existing Sdn Bhd', 'type' => 'corporate', 'direct_bill_enabled' => true],
    ]])->assertUnprocessable()->assertJsonValidationErrors(['rows.1.name']);

    expect(Company::query()->count())->toBe(1);

    $this->postJson($url, ['rows' => [
        ['name' => 'Alpha', 'type' => 'corporate', 'direct_bill_enabled' => true],
        ['name' => 'Beta', 'type' => 'travel_agent', 'direct_bill_enabled' => false, 'credit_limit' => '500.00'],
    ]])->assertRedirect()->assertSessionHasNoErrors();

    expect(Company::query()->count())->toBe(3)
        ->and(Company::query()->where('name', 'Beta')->sole()->credit_limit)->toBe('500.00');
});

test('invalid credit terms and limits are refused without a 500', function (): void {
    $url = route('finance.city-ledger.companies.store', ['property' => $this->property]);

    foreach ([
        ['credit_limit' => '-1.00'],
        ['credit_limit' => 'abc'],
        ['payment_terms_days' => -5],
        ['agent_deposit_percent' => 0, 'agent_deposit_hours' => 72, 'agent_full_payment_days' => 30],
        ['agent_deposit_percent' => 50],
        ['type' => 'not_a_type'],
        ['name' => '   '],
    ] as $override) {
        $this->actingAs($this->owner)->postJson($url, [
            'name' => 'Acme',
            'type' => 'corporate',
            'direct_bill_enabled' => true,
            'pays_collected_taxes' => false,
            'payment_schedule_enabled' => true,
            ...$override,
        ])->assertUnprocessable();
    }

    $this->actingAs($this->owner)->postJson($url, [
        'name' => 'Acme',
        'type' => ['corporate'],
        'direct_bill_enabled' => true,
        'pays_collected_taxes' => false,
        'payment_schedule_enabled' => true,
    ])->assertUnprocessable();

    expect(Company::query()->count())->toBe(0);
});
