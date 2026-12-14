<?php

declare(strict_types=1);

use App\Actions\EInvoice\SubmitFolioEInvoice;
use App\Actions\EInvoice\SubmitMonthlySummary;
use App\Enums\EInvoice\EInvoiceScope;
use App\Enums\EInvoice\EInvoiceStatus;
use App\Exceptions\ActionRefused;
use App\Integrations\MyInvois\FakeMyInvoisGateway;
use App\Models\EInvoice\EInvoiceSubmission;
use App\Models\EInvoice\EInvoiceSubmissionFolio;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Tests\Support\EInvoiceTestHelper;

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2027-01-02 09:00:00', 'Asia/Kuala_Lumpur'));
});

it('builds one general public summary for last month whose lines add up and carry no other sales', function (): void {
    [$property] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    EInvoiceTestHelper::closedGuestFolio($property, '300.00', 'RM1101-0101');
    EInvoiceTestHelper::closedGuestFolio($property, '450.25', 'RM1101-0102');
    EInvoiceTestHelper::closedGuestFolio($property, '20000.00', 'RM1101-0103');
    EInvoiceTestHelper::closedGuestFolio($property, '90.00', 'RM1101-0104', '2026-11-30 12:00:00');

    $result = app(SubmitMonthlySummary::class)($manager, $property, CarbonImmutable::parse('2026-12-01', 'Asia/Kuala_Lumpur'));

    expect($result['skipped_over_limit'])->toBe(['RM1101-0103']);
    expect($result['submissions'])->toHaveCount(1);
    $summary = $result['submissions'][0];
    $invoice = $summary->document_snapshot['Invoice'][0];

    expect($summary->scope)->toBe(EInvoiceScope::Monthly)
        ->and($summary->status)->toBe(EInvoiceStatus::Submitted)
        ->and($summary->total_amount)->toBe('750.25')
        ->and($invoice['InvoiceLine'])->toHaveCount(2)
        ->and($invoice['LegalMonetaryTotal'][0]['LineExtensionAmount'][0]['_'])->toBe(750.25)
        ->and($invoice['AccountingCustomerParty'][0]['Party'][0]['PartyIdentification'][0]['ID'][0]['_'])->toBe('EI00000000010');
    expect(json_encode($invoice, JSON_THROW_ON_ERROR))->not->toContain('POS')
        ->and(EInvoiceSubmissionFolio::query()->where('e_invoice_submission_id', $summary->id)->orderBy('line_number')->pluck('line_number')->all())->toBe([1, 2]);
});

it('keeps a stay in a summary out of its own e-invoice until the summary is cancelled', function (): void {
    [$property] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    $guestFolio = EInvoiceTestHelper::closedGuestFolio($property, '300.00', 'RM1101-0201');
    app(SubmitMonthlySummary::class)($manager, $property, CarbonImmutable::parse('2026-12-01', 'Asia/Kuala_Lumpur'));

    $company = EInvoiceTestHelper::closedCompanyFolio($property);
    $guestFolio->update(['payer_company_id' => $company->payer_company_id]);

    expect(fn () => app(SubmitFolioEInvoice::class)($manager, $property, $guestFolio->refresh()))
        ->toThrow(ActionRefused::class, 'monthly summary');
});

it('sends nothing for a month with no stays, and a summary is never sent twice for the same stays', function (): void {
    [$property] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    $gateway = app(FakeMyInvoisGateway::class);

    $empty = app(SubmitMonthlySummary::class)($manager, $property, CarbonImmutable::parse('2026-12-01', 'Asia/Kuala_Lumpur'));
    expect($empty['submissions'])->toBe([]);

    EInvoiceTestHelper::closedGuestFolio($property, '300.00', 'RM1101-0301');
    app(SubmitMonthlySummary::class)($manager, $property, CarbonImmutable::parse('2026-12-01', 'Asia/Kuala_Lumpur'));
    $again = app(SubmitMonthlySummary::class)($manager, $property, CarbonImmutable::parse('2026-12-01', 'Asia/Kuala_Lumpur'));

    expect($again['submissions'])->toBe([])
        ->and($gateway->submitted)->toHaveCount(1)
        ->and(EInvoiceSubmission::query()->where('scope', EInvoiceScope::Monthly->value)->count())->toBe(1);
});
