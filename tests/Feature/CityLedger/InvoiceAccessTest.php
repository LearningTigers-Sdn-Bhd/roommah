<?php

declare(strict_types=1);

use App\Actions\CityLedger\AllocateArPayment;
use App\Actions\CityLedger\IssueCreditNote;
use App\Actions\CityLedger\SettleToCityLedger;
use App\Enums\Staff\PermissionEnum;
use App\Models\CityLedger\ArInvoice;
use App\Models\Staff\Role;
use Illuminate\Support\Facades\DB;
use Tests\Support\CityLedgerTestHelper;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $setup = FrontDeskTestHelper::setupProperty();
    $this->property = $setup['property'];
    $this->owner = CityLedgerTestHelper::owner($this->property);
    $this->company = CityLedgerTestHelper::company($this->property);
    $unit = FrontDeskTestHelper::createOvernightUnit(
        $this->property,
        $setup['roomType'],
        $setup['ratePlan'],
        $setup['source'],
        '2026-06-10',
        '2026-06-12',
        $setup['room101'],
    );
    $folio = CityLedgerTestHelper::companyFolio($this->property, $unit['reservation'], $this->company, '500.00');
    $this->invoice = app(SettleToCityLedger::class)($this->owner, $folio)->invoice;
});

function invoiceUrl(object $test, string $name, array $extra = []): string
{
    return route('finance.city-ledger.invoices.'.$name, ['property' => $test->property->code, ...$extra]);
}

test('staff open the invoice page and its PDF', function (): void {
    $this->actingAs($this->owner)
        ->get(invoiceUrl($this, 'show', ['invoice' => $this->invoice->id]))
        ->assertOk();

    $this->get(invoiceUrl($this, 'pdf', ['invoice' => $this->invoice->id]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('an invoice links its folio, credit notes and reversible payments and explains blocked actions', function (): void {
    $url = invoiceUrl($this, 'show', ['invoice' => $this->invoice]);
    $this->actingAs($this->owner)->get($url)->assertInertia(fn ($page) => $page
        ->where('invoice.reservationId', $this->invoice->folio->reservation_id)->where('invoice.canReopen', true));
    $note = app(IssueCreditNote::class)($this->owner, $this->invoice, '100.00', 'Goodwill')->invoice;
    $payment = CityLedgerTestHelper::payment($this->company, ['amount' => '400.00']);
    app(AllocateArPayment::class)($this->owner, $payment, [$this->invoice->id => '400.00']);
    $this->get($url)->assertInertia(fn ($page) => $page->where('invoice.creditNotes.0.id', $note->id)
        ->where('invoice.allocations.0.paymentId', $payment->id)->where('invoice.canReopen', false)
        ->where('invoice.canVoid', false)->where('invoice.canCreditNote', false)->has('invoice.blockedBy', 1));
    $this->get(invoiceUrl($this, 'show', ['invoice' => $note]))->assertInertia(fn ($page) => $page
        ->where('invoice.originalId', $this->invoice->id)->where('invoice.canReopen', false));
});

test('another property cannot read the invoice', function (): void {
    $other = PropertyTestHelper::createProperty(live: true);
    $stranger = CityLedgerTestHelper::owner($other);

    $this->actingAs($stranger)
        ->get(route('finance.city-ledger.invoices.show', ['property' => $other->code, 'invoice' => $this->invoice->id]))
        ->assertNotFound();
});

test('voiding a credit note needs the credit note permission', function (): void {
    $note = app(IssueCreditNote::class)($this->owner, $this->invoice, '100.00', 'Goodwill')->invoice;
    $role = Role::create(['property_id' => $this->property->id, 'name' => 'invoice-clerk', 'guard_name' => 'web']);
    $role->syncPermissions([PermissionEnum::CompanyView->value, PermissionEnum::CityLedgerInvoice->value]);
    $clerk = PropertyTestHelper::addStaff($this->property, $role);

    $this->actingAs($clerk)
        ->post(invoiceUrl($this, 'void', ['invoice' => $note->id]))
        ->assertForbidden();
});

test('the invoice list runs the same queries for one invoice and for many', function (): void {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->owner)->get(invoiceUrl($this, 'index'))->assertOk();

        return count(DB::getQueryLog());
    };

    $count();
    $one = $count();
    ArInvoice::factory()->count(5)->create(['company_id' => $this->company->id, 'property_id' => $this->property->id]);

    expect($count())->toBe($one);
});
