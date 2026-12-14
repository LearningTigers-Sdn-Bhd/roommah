<?php

declare(strict_types=1);

use App\Actions\EInvoice\SubmitCityLedgerEInvoice;
use App\Actions\EInvoice\SubmitFolioEInvoice;
use App\Enums\CityLedger\ArInvoiceType;
use App\Enums\EInvoice\EInvoiceScope;
use App\Enums\EInvoice\EInvoiceStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Exceptions\ActionRefused;
use App\Integrations\MyInvois\FakeMyInvoisGateway;
use App\Models\CityLedger\ArInvoice;
use App\Models\EInvoice\EInvoiceSubmission;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\CityLedgerTestHelper;
use Tests\Support\EInvoiceTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2026-12-14 16:15:00', 'UTC'));
});

/** @return array{0: Property, 1: User, 2: ArInvoice} */
function cityLedgerInvoice(array $attributes = []): array
{
    [$property] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    $folio = EInvoiceTestHelper::closedCompanyFolio($property, '800.00', 'RM1101-0500');
    $invoice = CityLedgerTestHelper::invoice($folio->payerCompany, [
        'folio_id' => $folio->id,
        'type' => ArInvoiceType::Invoice,
        'number' => 'AR-2026-0001',
        'amount' => '800.00',
        ...$attributes,
    ]);

    return [$property, $manager, $invoice];
}

it('sends a City ledger invoice once, under its own number, to the company', function (): void {
    [$property, $manager, $invoice] = cityLedgerInvoice();
    $submit = app(SubmitCityLedgerEInvoice::class);

    $first = $submit($manager, $property, $invoice);
    $second = $submit($manager, $property, $invoice);

    expect($second->id)->toBe($first->id)
        ->and($first->scope)->toBe(EInvoiceScope::CityLedger)
        ->and($first->document_number)->toBe('AR-2026-0001')
        ->and($first->status)->toBe(EInvoiceStatus::Submitted)
        ->and(app(FakeMyInvoisGateway::class)->submitted)->toHaveCount(1);
    expect(EInvoiceSubmission::query()->where('ar_invoice_id', $invoice->id)->count())->toBe(1);
});

it('keeps the stay out of its own e-invoice while the City ledger invoice is live', function (): void {
    [$property, $manager, $invoice] = cityLedgerInvoice();
    app(SubmitCityLedgerEInvoice::class)($manager, $property, $invoice);
    $folio = $invoice->folio;

    expect(fn () => app(SubmitFolioEInvoice::class)($manager, $property, $folio))
        ->toThrow(ActionRefused::class, 'City ledger');
});

it('refuses a void City ledger invoice', function (): void {
    [$property, $manager, $void] = cityLedgerInvoice();
    // The view reads a void from a reversal row, so a void invoice is one with a reversal.
    DB::table('ar_reversals')->insert(['property_id' => $property->id, 'invoice_id' => $void->id, 'posted_on' => '2026-12-14', 'created_by' => $manager->id, 'created_at' => now(), 'reason' => 'Entered in error']);
    expect(fn () => app(SubmitCityLedgerEInvoice::class)($manager, $property, $void))->toThrow(ActionRefused::class, 'live City ledger');

    expect(EInvoiceSubmission::query()->count())->toBe(0);
});

it('answers 404 to another property\'s invoice and to a malformed id, and 403 to a role without the permission', function (): void {
    [$property, $manager, $invoice] = cityLedgerInvoice();
    [$other, , $foreign] = cityLedgerInvoice(['number' => 'AR-9999-0001']);
    $desk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);

    $this->actingAs($desk)->post(route('finance.e-invoices.city-ledger.store', [$property, $invoice]))->assertForbidden();
    $this->actingAs($manager)->post(route('finance.e-invoices.city-ledger.store', [$property, $foreign]))->assertNotFound();
    $this->actingAs($manager)->post('/p/'.$property->code.'/finance/e-invoices/city-ledger/abc')->assertNotFound();
    $this->actingAs($manager)->post('/p/'.$property->code.'/finance/e-invoices/city-ledger/99999999999999999999')->assertNotFound();
    expect(EInvoiceSubmission::query()->count())->toBe(0);
});
