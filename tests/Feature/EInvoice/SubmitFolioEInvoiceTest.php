<?php

declare(strict_types=1);

use App\Actions\EInvoice\RefreshEInvoiceStatus;
use App\Actions\EInvoice\SubmitFolioEInvoice;
use App\Enums\EInvoice\EInvoiceStatus;
use App\Exceptions\ActionRefused;
use App\Integrations\MyInvois\FakeMyInvoisGateway;
use App\Integrations\MyInvois\MyInvoisApiException;
use App\Integrations\MyInvois\MyInvoisLoginFailed;
use App\Models\Companies\Company;
use App\Models\EInvoice\EInvoiceSubmission;
use App\Models\EInvoice\PropertyEInvoiceSetting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Tests\Support\EInvoiceTestHelper;

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2026-12-14 16:15:00', 'UTC'));
});

it('sends a folio once: a second request returns the live record and sends nothing', function (): void {
    [$property] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    $folio = EInvoiceTestHelper::closedCompanyFolio($property);
    $gateway = app(FakeMyInvoisGateway::class);

    $first = app(SubmitFolioEInvoice::class)($manager, $property, $folio);
    $second = app(SubmitFolioEInvoice::class)($manager, $property, $folio);

    expect($second->id)->toBe($first->id)
        ->and($first->refresh()->status)->toBe(EInvoiceStatus::Submitted)
        ->and($gateway->submitted)->toHaveCount(1);
    expect(EInvoiceSubmission::query()->where('folio_id', $folio->id)->count())->toBe(1);
});

it('does not resubmit after a lost answer: the status check finds LHDN\'s copy by its number', function (): void {
    [$property] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    $folio = EInvoiceTestHelper::closedCompanyFolio($property);
    $gateway = app(FakeMyInvoisGateway::class);
    $gateway->loseNextAnswer = true;

    $record = app(SubmitFolioEInvoice::class)($manager, $property, $folio);
    expect($record->status)->toBe(EInvoiceStatus::Pending)
        ->and($record->failure_reason)->toBe('unconfirmed')
        ->and($record->send_started_at)->not->toBeNull();

    $settings = PropertyEInvoiceSetting::query()->where('property_id', $property->id)->firstOrFail();
    $checked = app(RefreshEInvoiceStatus::class)($settings, $record);

    expect($checked->status)->toBe(EInvoiceStatus::Submitted)
        ->and($checked->lhdn_uuid)->not->toBeNull()
        ->and($gateway->submitted)->toHaveCount(1);
});

it('filters submissions across the property and exposes only safe retry references', function (): void {
    [$property] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    $folio = EInvoiceTestHelper::closedCompanyFolio($property);
    $record = app(SubmitFolioEInvoice::class)($manager, $property, $folio);
    $url = route('finance.e-invoices.index', $property);
    $this->actingAs($manager)->get($url.'?search=1101&scope=folio&status=submitted')->assertInertia(fn ($page) => $page
        ->where('submissions.total', 1)->missing('submissions.data.0.document_snapshot'));
    foreach (['search=absent', 'status=valid', 'scope=monthly'] as $query) {
        $this->get($url.'?'.$query)->assertInertia(fn ($page) => $page->where('submissions.total', 0));
    }
    $this->getJson($url.'?status[]=bad')->assertUnprocessable();
    $this->get(route('finance.e-invoices.show', [$property, $record->id]))->assertInertia(fn ($page) => $page
        ->where('submission.folio_id', $folio->id)->missing('submission.buyer_snapshot')->missing('submission.rejection_reasons'));
});

it('marks a login failure as not sent and lets the next request send a fresh number', function (): void {
    [$property] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    $folio = EInvoiceTestHelper::closedCompanyFolio($property);
    $gateway = app(FakeMyInvoisGateway::class);
    $gateway->nextFailure = new MyInvoisLoginFailed('login refused', 401);

    $failed = app(SubmitFolioEInvoice::class)($manager, $property, $folio);
    expect($failed->status)->toBe(EInvoiceStatus::Invalid)
        ->and($failed->failure_reason)->toBe('login_failed')
        ->and($failed->sent_at)->toBeNull();

    $again = app(SubmitFolioEInvoice::class)($manager, $property, $folio);
    expect($again->id)->not->toBe($failed->id)
        ->and($again->document_number)->toBe('RM1101-0001-2')
        ->and($again->status)->toBe(EInvoiceStatus::Submitted);
});

it('records a refusal from LHDN as invalid with its reason, and keeps the document for review', function (): void {
    [$property] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    $folio = EInvoiceTestHelper::closedCompanyFolio($property);
    app(FakeMyInvoisGateway::class)->nextFailure = new MyInvoisApiException('bad request', 400, ['error' => 'bad']);

    $record = app(SubmitFolioEInvoice::class)($manager, $property, $folio);

    expect($record->status)->toBe(EInvoiceStatus::Invalid)
        ->and($record->failure_reason)->toBe('refused')
        ->and($record->document_snapshot)->toHaveKey('Invoice');
});

it('refuses when e-invoices are off, when a buyer detail is missing, and when the folio is still open', function (): void {
    [$property, $settings] = EInvoiceTestHelper::property(enabled: false);
    [$manager] = EInvoiceTestHelper::staff($property);
    $folio = EInvoiceTestHelper::closedCompanyFolio($property);
    $submit = app(SubmitFolioEInvoice::class);

    expect(fn () => $submit($manager, $property, $folio))->toThrow(ActionRefused::class);

    $settings->update(['enabled' => true]);
    Company::query()->whereKey($folio->payer_company_id)->update(['tin' => null]);
    expect(fn () => $submit($manager, $property, $folio->refresh()))->toThrow(ActionRefused::class, 'tax number (TIN)');

    Company::query()->whereKey($folio->payer_company_id)->update(['tin' => 'C11223344550']);
    $folio->update(['status' => 'open']);
    expect(fn () => $submit($manager, $property, $folio->refresh()))->toThrow(ActionRefused::class, 'Close the folio');
    expect(EInvoiceSubmission::query()->count())->toBe(0);
});

it('answers 403 to a role without e-invoice management and 404 to another property\'s folio', function (): void {
    [$property] = EInvoiceTestHelper::property();
    [$manager, $desk] = EInvoiceTestHelper::staff($property);
    $folio = EInvoiceTestHelper::closedCompanyFolio($property);
    $url = route('finance.e-invoices.folios.store', [$property, $folio]);

    $this->actingAs($desk)->post($url)->assertForbidden();

    [$other] = EInvoiceTestHelper::property();
    $foreign = EInvoiceTestHelper::closedCompanyFolio($other, '50.00', 'RM9999-0001');
    $this->actingAs($manager)->post(route('finance.e-invoices.folios.store', [$property, $foreign]))->assertNotFound();
    $this->actingAs($manager)->post('/p/'.$property->code.'/finance/e-invoices/folios/abc')->assertNotFound();
    $this->actingAs($manager)->post('/p/'.$property->code.'/finance/e-invoices/folios/99999999999999999999')->assertNotFound();
    expect(EInvoiceSubmission::query()->count())->toBe(0);
});

it('never puts the secrets in a settings or submission JSON', function (): void {
    [$property, $settings] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    $folio = EInvoiceTestHelper::closedCompanyFolio($property);
    $record = app(SubmitFolioEInvoice::class)($manager, $property, $folio);

    $json = json_encode([$settings->fresh(), $record->refresh()], JSON_THROW_ON_ERROR);

    expect($json)->not->toContain('secret-do-not-leak')
        ->and($json)->not->toContain('BEGIN PRIVATE KEY')
        ->and($json)->not->toContain('InvoiceLine');
});

it('builds the document with the folio total and the exact LHDN buyer', function (): void {
    [$property] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    $folio = EInvoiceTestHelper::closedCompanyFolio($property, '1234.56');

    $record = app(SubmitFolioEInvoice::class)($manager, $property, $folio);
    $invoice = $record->document_snapshot['Invoice'][0];

    expect($record->total_amount)->toBe('1234.56')
        ->and($invoice['LegalMonetaryTotal'][0]['PayableAmount'][0]['_'])->toBe(1234.56)
        ->and($invoice['AccountingCustomerParty'][0]['Party'][0]['PartyIdentification'][0]['ID'][0]['_'])->toBe('C11223344550')
        ->and($invoice['InvoiceLine'])->toHaveCount(1);
});
