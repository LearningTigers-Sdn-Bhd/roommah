<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\ArPayment;
use App\Models\Companies\Company;
use App\Models\Staff\Role;
use App\Services\CityLedger\ArInvoiceBalance;
use Illuminate\Support\Str;
use Tests\Support\CityLedgerTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->property = PropertyTestHelper::createProperty(live: true);
    $this->owner = CityLedgerTestHelper::owner($this->property);
    CityLedgerTestHelper::openBusinessDate($this->property, '2026-10-14');
    $this->company = CityLedgerTestHelper::company($this->property);
});

test('recording a payment only allows automatic allocation with allocation permission', function (): void {
    $role = Role::create(['property_id' => $this->property->id, 'name' => 'Payment clerk', 'guard_name' => 'web']);
    $role->syncPermissions([PermissionEnum::CompanyView->value, PermissionEnum::CityLedgerPayment->value]);
    $clerk = PropertyTestHelper::addStaff($this->property, $role);
    $invoice = CityLedgerTestHelper::invoice($this->company, ['amount' => '100.00']);
    $url = route('finance.city-ledger.companies.payments.store', [$this->property, $this->company]);
    $payment = [
        'payment_method_id' => CityLedgerTestHelper::bankMethod($this->property)->id,
        'amount' => '30.00',
        'reference' => 'TRANSFER-1',
        'idempotency_key' => (string) Str::uuid(),
    ];

    $this->actingAs($clerk)->post($url, $payment + ['allocate' => true])->assertForbidden();
    $this->assertDatabaseMissing('ar_payments', ['company_id' => $this->company->id]);

    $this->post($url, $payment)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('ar_payments', ['company_id' => $this->company->id, 'auto_allocate' => false]);
    expect(app(ArInvoiceBalance::class)->forInvoice($invoice))->toBe('100.00');

    $payment['idempotency_key'] = (string) Str::uuid();
    $this->actingAs($this->owner)->post($url, $payment + ['allocate' => true])->assertSessionHasNoErrors();
    expect(app(ArInvoiceBalance::class)->forInvoice($invoice->refresh()))->toBe('70.00');
});

test('a historical statement defaults to the selected month and refuses an inverted range', function (): void {
    $route = route('finance.city-ledger.companies.statement', ['property' => $this->property, 'company' => $this->company]);
    CityLedgerTestHelper::invoice($this->company, ['issued_on' => '2026-09-28', 'amount' => '300.00']);

    $this->actingAs($this->owner)->get($route.'?to=2026-09-20')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('statement.from', '2026-09-01')
            ->where('statement.closingBalance', '0.00'));
    $this->getJson($route.'?from=2026-09-22&to=2026-09-20')->assertUnprocessable()->assertJsonValidationErrors('from');
});

test('the company, invoice, payment, statement and aging pages answer for staff with company.view', function (): void {
    $invoice = CityLedgerTestHelper::invoice($this->company, ['amount' => '500.00']);
    $payment = CityLedgerTestHelper::payment($this->company, ['amount' => '100.00']);

    $this->actingAs($this->owner)->get(route('finance.city-ledger.companies.index', ['property' => $this->property]))->assertOk();
    $this->get(route('finance.city-ledger.companies.show', ['property' => $this->property, 'company' => $this->company]))->assertOk();
    $this->get(route('finance.city-ledger.companies.payments.index', ['property' => $this->property, 'company' => $this->company]))->assertOk();
    $this->get(route('finance.city-ledger.companies.statement', ['property' => $this->property, 'company' => $this->company]))->assertOk();
    $this->get(route('finance.city-ledger.invoices.index', ['property' => $this->property]))->assertOk();
    $this->get(route('finance.city-ledger.invoices.show', ['property' => $this->property, 'invoice' => $invoice]))->assertOk();
    $this->get(route('finance.city-ledger.aging', ['property' => $this->property]))->assertOk();
    $this->get(route('finance.city-ledger.aging.csv', ['property' => $this->property]))->assertOk();
    $this->get(route('finance.city-ledger.companies.payments.receipt', ['property' => $this->property, 'company' => $this->company, 'payment' => $payment]))->assertOk();
});

test('a staff member without the permission is refused and a foreign document answers 404', function (): void {
    $housekeeping = PropertyTestHelper::addStaff($this->property, DefaultRoleEnum::Housekeeping);
    $other = PropertyTestHelper::createProperty(live: true);
    $foreign = Company::factory()->for($other)->create(['name' => 'Foreign Co']);
    $foreignInvoice = ArInvoice::factory()->create(['property_id' => $other->id, 'company_id' => $foreign->id]);
    $otherPayment = ArPayment::factory()->create(['property_id' => $other->id, 'company_id' => $foreign->id]);

    $this->actingAs($housekeeping)
        ->get(route('finance.city-ledger.companies.index', ['property' => $this->property]))
        ->assertForbidden();

    $this->actingAs($this->owner)
        ->get(route('finance.city-ledger.companies.show', ['property' => $this->property, 'company' => $foreign]))
        ->assertNotFound();

    $this->actingAs($this->owner)
        ->get(route('finance.city-ledger.invoices.show', ['property' => $this->property, 'invoice' => $foreignInvoice]))
        ->assertNotFound();

    $this->actingAs($this->owner)
        ->get(route('finance.city-ledger.companies.payments.receipt', [
            'property' => $this->property,
            'company' => $this->company,
            'payment' => $otherPayment,
        ]))->assertNotFound();
});

test('malformed company ids are not found', function (string $id): void {
    $this->actingAs($this->owner)
        ->get(route('finance.city-ledger.companies.show', ['property' => $this->property, 'company' => $id]))
        ->assertNotFound();
})->with(['abc', '99999999999999999999']);

test('void and credit note need their permissions and answer a field error on refusal', function (): void {
    $invoice = CityLedgerTestHelper::invoice($this->company, ['amount' => '500.00']);

    $frontDesk = PropertyTestHelper::addStaff($this->property, DefaultRoleEnum::FrontDesk);

    $this->actingAs($frontDesk)
        ->post(route('finance.city-ledger.invoices.credit-notes.store', ['property' => $this->property, 'invoice' => $invoice]), [
            'amount' => '10.00',
            'reason' => 'Test',
        ])->assertForbidden();

    $this->actingAs($this->owner)
        ->post(route('finance.city-ledger.invoices.credit-notes.store', ['property' => $this->property, 'invoice' => $invoice]), [
            'amount' => '9999.00',
            'reason' => 'Too much',
        ])->assertSessionHasErrors('invoice');

    Role::query()->where('property_id', $this->property->id)->where('default_role', DefaultRoleEnum::Finance)->firstOrFail()
        ->givePermissionTo(PermissionEnum::CityLedgerCreditNote->value);

    $finance = PropertyTestHelper::addStaff($this->property, DefaultRoleEnum::Finance);

    $this->actingAs($finance)
        ->post(route('finance.city-ledger.invoices.credit-notes.store', ['property' => $this->property, 'invoice' => $invoice]), [
            'amount' => '100.00',
            'reason' => 'Goodwill',
        ])->assertSessionHasNoErrors();

    expect(app(ArInvoiceBalance::class)->forInvoice($invoice->refresh()))->toBe('400.00');
});

test('settling through the folio route needs city-ledger.invoice', function (): void {
    $this->actingAs($this->owner)->get(route('finance.city-ledger.aging', ['property' => $this->property]))->assertOk();

    $housekeeping = PropertyTestHelper::addStaff($this->property, DefaultRoleEnum::Housekeeping);

    $this->actingAs($housekeeping)
        ->get(route('finance.city-ledger.aging', ['property' => $this->property]))
        ->assertForbidden();
});
