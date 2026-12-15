<?php

declare(strict_types=1);

use App\Actions\CityLedger\IssueCreditNote;
use App\Actions\CityLedger\SettleToCityLedger;
use App\Actions\CityLedger\VoidArInvoice;
use App\Actions\CityLedger\VoidInvoiceAndReopenFolio;
use App\Actions\Folio\ReopenFolio;
use App\Actions\Folio\ReverseLine;
use App\Actions\Payments\RequestOnlineRefund;
use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\Folio\FolioStatus;
use App\Enums\Payments\PaymentMode;
use App\Enums\Reservations\UnitStatus;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Folio\FolioLine;
use App\Models\Payments\GatewayPayment;
use App\Models\Payments\Payment;
use App\Models\Staff\Role;
use App\Services\CityLedger\ArInvoiceBalance;
use App\Services\CityLedger\ArInvoiceResult;
use App\Services\Folio\FolioBalance;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\BookingEngine\BookingFixture;
use Tests\Support\CityLedgerTestHelper;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $setup = FrontDeskTestHelper::setupProperty();
    $this->property = $setup['property'];
    $this->owner = CityLedgerTestHelper::owner($this->property);
    $this->company = CityLedgerTestHelper::company($this->property, ['direct_bill_enabled' => true]);
    $this->unit = FrontDeskTestHelper::createOvernightUnit(
        $this->property,
        $setup['roomType'],
        $setup['ratePlan'],
        $setup['source'],
        '2026-06-10',
        '2026-06-12',
        $setup['room101'],
    );
});

test('the selected folio warns about credit before settlement and links the live invoice afterwards', function (): void {
    $this->company->update(['credit_limit' => '100.00']);
    $reservation = $this->unit['reservation'];
    $folio = CityLedgerTestHelper::companyFolio($this->property, $reservation, $this->company, '500.00');
    $url = route('reservations.folio', [$this->property, $reservation, 'folio' => $folio->id]);
    $this->actingAs($this->owner)->get($url)->assertInertia(fn ($page) => $page
        ->where('folio.canSettle', true)->where('folio.creditWarning', fn ($warning) => str_contains($warning, '400.00')));
    $invoice = app(SettleToCityLedger::class)($this->owner, $folio)->invoice;
    $this->get($url)->assertInertia(fn ($page) => $page->where('folio.canSettle', false)->where('folio.arInvoiceId', $invoice->id));
});

test('a clerk who can issue but not view invoices returns to the folio after settlement', function (): void {
    $role = Role::create(['property_id' => $this->property->id, 'name' => 'Settlement only', 'guard_name' => 'web']);
    $role->syncPermissions(['reservations.view', 'city-ledger.invoice']);
    $actor = PropertyTestHelper::addStaff($this->property, $role);
    $reservation = $this->unit['reservation'];
    $folio = CityLedgerTestHelper::companyFolio($this->property, $reservation, $this->company, '500.00');
    $url = route('reservations.folio', [$this->property, $reservation]);
    $this->actingAs($actor)->from($url)->post(route('reservations.folios.city-ledger', [$this->property, $reservation, $folio]))
        ->assertSessionHasNoErrors()->assertRedirect($url);
    expect($folio->refresh()->status)->toBe(FolioStatus::Closed);
});

test('settling posts one direct bill line, closes the folio and issues the invoice', function (): void {
    $folio = CityLedgerTestHelper::companyFolio($this->property, $this->unit['reservation'], $this->company, '500.00');

    $result = app(SettleToCityLedger::class)($this->owner, $folio);

    expect($result->isRefused())->toBeFalse();

    $folio->refresh();
    expect($folio->status)->toBe(FolioStatus::Closed)
        ->and($folio->invoice_number)->not->toBeNull();

    $invoice = $result->invoice;
    expect($invoice)->not->toBeNull()
        ->and($invoice->status)->toBe(ArInvoiceStatus::Open)
        ->and((string) $invoice->amount)->toBe('500.00')
        ->and($invoice->number)->toBe($folio->invoice_number);

    $directBill = FolioLine::query()->where('folio_id', $folio->id)->where('idempotency_key', 'like', 'city-ledger:%')->get();
    expect($directBill)->toHaveCount(1)
        ->and((string) $directBill[0]->amount)->toBe('-500.00');
});

test('a pending online refund refuses settlement before any ledger write', function (): void {
    Notification::fake();
    $setup = BookingFixture::make();
    [, $token] = paymentPlaceHold($setup);
    $orderId = (string) paymentStart($setup, $token)->json('order_id');
    paymentWebhook(PaymentMode::Test, 'order.paid', paidOrderPayload($orderId))->assertOk();
    $payment = Payment::query()->sole();
    $folio = $payment->folio;
    $owner = CityLedgerTestHelper::owner($setup['property']);
    $company = CityLedgerTestHelper::company($setup['property'], ['direct_bill_enabled' => true]);
    $folio->forceFill(['payer_company_id' => $company->id, 'payer_guest_id' => null])->save();
    $folio->reservation->units()->update(['status' => UnitStatus::Cancelled]);
    CityLedgerTestHelper::postLine($folio, '500.00');
    app(RequestOnlineRefund::class)($owner, GatewayPayment::query()->sole(), [
        ['payment' => $payment, 'amount' => '50.00'],
    ], '50.00', 'pending-on-company-folio');

    $lines = FolioLine::query()->where('folio_id', $folio->id)->count();
    expect(app(SettleToCityLedger::class)($owner, $folio)->refusal)->toBe(ArInvoiceResult::REFUSAL_ONLINE_REFUND_PENDING)
        ->and($folio->refresh()->status)->toBe(FolioStatus::Open)
        ->and(FolioLine::query()->where('folio_id', $folio->id)->count())->toBe($lines);
    $this->assertDatabaseCount('ar_invoices', 0);
});

test('a repeated settle writes nothing more and cannot make a second invoice', function (): void {
    $folio = CityLedgerTestHelper::companyFolio($this->property, $this->unit['reservation'], $this->company, '500.00');

    $first = app(SettleToCityLedger::class)($this->owner, $folio);
    $second = app(SettleToCityLedger::class)($this->owner, $folio->refresh());

    expect($first->isRefused())->toBeFalse()
        ->and($second->isRefused())->toBeTrue()
        ->and($second->refusal)->toBe(ArInvoiceResult::REFUSAL_FOLIO_NOT_OPEN);
});

test('a master folio with a unit in house cannot settle', function (): void {
    $folio = CityLedgerTestHelper::companyFolio($this->property, $this->unit['reservation'], $this->company, '500.00');
    $this->unit['unit']->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()])->save();

    $result = app(SettleToCityLedger::class)($this->owner, $folio);

    expect($result->isRefused())->toBeTrue()
        ->and($result->refusal)->toBe(ArInvoiceResult::REFUSAL_UNITS_IN_HOUSE);

    expect(FolioLine::query()->where('idempotency_key', 'like', 'city-ledger:%')->count())->toBe(0);
});

test('settle refuses without a company payer', function (): void {
    $folio = CityLedgerTestHelper::companyFolio($this->property, $this->unit['reservation'], $this->company, '500.00');
    $folio->payer_company_id = null;
    $folio->save();

    expect(app(SettleToCityLedger::class)($this->owner, $folio)->refusal)
        ->toBe(ArInvoiceResult::REFUSAL_NO_COMPANY_PAYER);
});

test('settle refuses when direct billing is off and when nothing is owed', function (): void {
    $this->company->update(['direct_bill_enabled' => false]);
    $folio = CityLedgerTestHelper::companyFolio($this->property, $this->unit['reservation'], $this->company, '500.00');

    expect(app(SettleToCityLedger::class)($this->owner, $folio)->refusal)
        ->toBe(ArInvoiceResult::REFUSAL_DIRECT_BILL_NOT_ALLOWED);
    expect($folio->refresh()->status)->toBe(FolioStatus::Open);

    $this->company->update(['direct_bill_enabled' => true]);
    $folio->refresh();
    $folio->lines()->create([
        'property_id' => $folio->property_id,
        'transaction_code_id' => $folio->lines()->first()->transaction_code_id,
        'posting_group' => (string) Str::uuid(),
        'kind' => 'payment',
        'description' => 'Paid',
        'quantity' => 1,
        'unit_amount' => '-500.00',
        'amount' => '-500.00',
        'posting_date' => '2026-10-14',
        'service_date' => '2026-10-14',
        'idempotency_key' => 'test-payment:'.Str::uuid(),
    ]);

    expect(app(SettleToCityLedger::class)($this->owner, $folio->refresh())->refusal)
        ->toBe(ArInvoiceResult::REFUSAL_NOTHING_TO_SETTLE);
});

test('a credit note reduces the balance and leaves the folio closed', function (): void {
    $folio = CityLedgerTestHelper::companyFolio($this->property, $this->unit['reservation'], $this->company, '500.00');
    $invoice = app(SettleToCityLedger::class)($this->owner, $folio)->invoice;

    $result = app(IssueCreditNote::class)($this->owner, $invoice, '100.00', 'Goodwill');

    expect($result->isRefused())->toBeFalse()
        ->and(app(ArInvoiceBalance::class)->forInvoice($invoice->refresh()))->toBe('400.00')
        ->and($folio->refresh()->status)->toBe(FolioStatus::Closed);

    $over = app(IssueCreditNote::class)($this->owner, $invoice, '9999.00', 'Too much');

    expect($over->isRefused())->toBeTrue()
        ->and($over->refusal)->toBe(ArInvoiceResult::REFUSAL_CREDIT_EXCEEDS_BALANCE);
});

test('void and reopen restores the folio and allows settling again with a new number', function (): void {
    $folio = CityLedgerTestHelper::companyFolio($this->property, $this->unit['reservation'], $this->company, '500.00');
    $invoice = app(SettleToCityLedger::class)($this->owner, $folio)->invoice;

    $voided = app(VoidInvoiceAndReopenFolio::class)($this->owner, $invoice);

    expect($voided->isRefused())->toBeFalse();
    expect($invoice->refresh()->status)->toBe(ArInvoiceStatus::Void);
    expect($folio->refresh()->status)->toBe(FolioStatus::Open);

    $again = app(SettleToCityLedger::class)($this->owner, $folio->refresh());

    expect($again->isRefused())->toBeFalse()
        ->and($again->invoice?->id)->not->toBe($invoice->id);
});

test('a folio can be voided, reopened and settled more than once', function (): void {
    $folio = CityLedgerTestHelper::companyFolio($this->property, $this->unit['reservation'], $this->company, '500.00');

    foreach (range(1, 2) as $ignored) {
        $invoice = app(SettleToCityLedger::class)($this->owner, $folio->refresh())->invoice;
        expect(app(VoidInvoiceAndReopenFolio::class)($this->owner, $invoice)->isRefused())->toBeFalse();
    }

    expect(app(FolioBalance::class)->forFolio($folio->refresh()))->toBe('500.00');
});

test('voiding only the invoice still lets staff reopen the folio and reverse the city ledger line', function (): void {
    $folio = CityLedgerTestHelper::companyFolio($this->property, $this->unit['reservation'], $this->company, '500.00');
    $invoice = app(SettleToCityLedger::class)($this->owner, $folio)->invoice;
    app(VoidArInvoice::class)($this->owner, $invoice);
    app(ReopenFolio::class)($this->owner, $folio->refresh());
    $line = $folio->lines()->where('idempotency_key', 'like', 'city-ledger:%')->firstOrFail();

    expect(app(ReverseLine::class)($this->owner, $line)->isRefused())->toBeFalse()
        ->and(app(FolioBalance::class)->forFolio($folio->refresh()))->toBe('500.00');
});

test('an issued invoice keeps the values it was issued with', function (): void {
    $this->company->update(['brn' => 'OLD-1']);
    $folio = CityLedgerTestHelper::companyFolio($this->property, $this->unit['reservation'], $this->company, '500.00');
    $invoice = app(SettleToCityLedger::class)($this->owner, $folio)->invoice;
    $name = $this->company->name;

    $this->company->update(['name' => 'Renamed Sdn Bhd', 'brn' => 'NEW-2']);

    expect($invoice->refresh()->document['company'])->toMatchArray(['name' => $name, 'brn' => 'OLD-1'])
        ->and($invoice->document['lines'])->toEqual([['description' => 'Room charge', 'amount' => '500.00']]);
});

test('a credit note is refused without an open business date', function (): void {
    $folio = CityLedgerTestHelper::companyFolio($this->property, $this->unit['reservation'], $this->company, '500.00');
    $invoice = app(SettleToCityLedger::class)($this->owner, $folio)->invoice;
    BusinessDate::query()->where('property_id', $this->property->id)->delete();

    expect(app(IssueCreditNote::class)($this->owner, $invoice, '100.00', 'Goodwill')->refusal)
        ->toBe(ArInvoiceResult::REFUSAL_NO_BUSINESS_DATE);
});
