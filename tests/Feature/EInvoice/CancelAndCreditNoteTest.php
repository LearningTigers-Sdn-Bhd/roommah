<?php

declare(strict_types=1);

use App\Actions\EInvoice\CancelEInvoice;
use App\Actions\EInvoice\IssueEInvoiceCreditNote;
use App\Actions\EInvoice\RefreshEInvoiceStatus;
use App\Actions\EInvoice\SubmitFolioEInvoice;
use App\Data\EInvoice\EInvoiceLine;
use App\Data\EInvoice\EInvoiceTax;
use App\Enums\EInvoice\EInvoiceStatus;
use App\Enums\EInvoice\EInvoiceType;
use App\Exceptions\ActionRefused;
use App\Integrations\MyInvois\FakeMyInvoisGateway;
use App\Models\EInvoice\EInvoiceSubmission;
use App\Models\EInvoice\PropertyEInvoiceSetting;
use App\Services\EInvoice\EInvoiceDocumentBuilder;
use App\Services\EInvoice\SupplierDetails;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Tests\Support\EInvoiceTestHelper;

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2026-12-14 16:15:00', 'UTC'));
});

/** A valid e-invoice for a 1000.00 folio, validated now. */
function validEInvoice(): array
{
    [$property] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    $folio = EInvoiceTestHelper::closedCompanyFolio($property, '1000.00');
    $record = app(SubmitFolioEInvoice::class)($manager, $property, $folio);
    app(FakeMyInvoisGateway::class)->markValid($record->document_number);
    $settings = PropertyEInvoiceSetting::query()->where('property_id', $property->id)->firstOrFail();
    $valid = app(RefreshEInvoiceStatus::class)($settings, $record->refresh());

    return [$property, $manager, $valid];
}

it('cancels a valid e-invoice inside the 72-hour window and refuses it after', function (): void {
    [$property, $manager, $valid] = validEInvoice();
    expect($valid->status)->toBe(EInvoiceStatus::Valid);

    $cancelled = app(CancelEInvoice::class)($manager, $property, $valid->id, 'Guest asked for a new invoice');
    expect($cancelled->status)->toBe(EInvoiceStatus::Cancelled)
        ->and($cancelled->cancel_reason)->toBe('Guest asked for a new invoice');

    [$property2, $manager2, $late] = validEInvoice();
    $late->update(['validated_at' => now()->subHours(73)]);
    expect(fn () => app(CancelEInvoice::class)($manager2, $property2, $late->id, 'Too late'))
        ->toThrow(ActionRefused::class, '72-hour');
    expect($late->refresh()->status)->toBe(EInvoiceStatus::Valid);
});

it('refuses a cancellation with no reason, and a note that is still live', function (): void {
    [$property, $manager, $valid] = validEInvoice();

    expect(fn () => app(CancelEInvoice::class)($manager, $property, $valid->id, '   '))->toThrow(ActionRefused::class, 'reason');

    app(IssueEInvoiceCreditNote::class)($manager, $property, $valid->id, BigDecimal::of('100.00'), false);
    expect(fn () => app(CancelEInvoice::class)($manager, $property, $valid->id, 'Mistake'))
        ->toThrow(ActionRefused::class, 'credit note');
});

it('lets credit notes take off no more than what is left on the e-invoice', function (): void {
    [$property, $manager, $valid] = validEInvoice();
    $issue = app(IssueEInvoiceCreditNote::class);

    $first = $issue($manager, $property, $valid->id, BigDecimal::of('600.00'), false);
    expect($first->status)->toBe(EInvoiceStatus::Submitted);

    expect(fn () => $issue($manager, $property, $valid->id, BigDecimal::of('500.01'), false))
        ->toThrow(ActionRefused::class, 'RM 400.00');

    $second = $issue($manager, $property, $valid->id, BigDecimal::of('400.00'), true);
    expect($second->type->value)->toBe('04')
        ->and(EInvoiceSubmission::query()->where('original_submission_id', $valid->id)->count())->toBe(2);
    expect(fn () => $issue($manager, $property, $valid->id, BigDecimal::of('0.01'), false))->toThrow(ActionRefused::class);
});

/** Gives the e-invoice the lines LHDN received: each is [amount, SST at 8% or null, tourism tax or null]. */
function withTaxedLines(EInvoiceSubmission $valid, array $lines): void
{
    $supplier = app(SupplierDetails::class)->from(PropertyEInvoiceSetting::query()->where('property_id', $valid->property_id)->firstOrFail());
    $built = app(EInvoiceDocumentBuilder::class)->build('X', EInvoiceType::Invoice, now(), $supplier, (array) $valid->buyer_snapshot, array_map(
        static fn (array $line): EInvoiceLine => new EInvoiceLine('Room', BigDecimal::of($line[0]), array_values(array_filter([
            $line[1] === null ? null : new EInvoiceTax('02', BigDecimal::of('8'), BigDecimal::of($line[0]), BigDecimal::of($line[1])),
            $line[2] === null ? null : new EInvoiceTax('03', null, BigDecimal::of($line[0]), BigDecimal::of($line[2])),
        ]))),
        $lines,
    ));
    $snapshot = $valid->document_snapshot;
    $snapshot['Invoice'][0]['InvoiceLine'] = $built['payload']['Invoice'][0]['InvoiceLine'];
    $valid->update(['document_snapshot' => $snapshot, 'total_amount' => (string) $built['total'], 'tax_amount' => (string) $built['tax']]);
}

it('credits a stay with tax: SST comes off in proportion, tourism tax only with the whole amount', function (): void {
    [$property, $manager, $valid] = validEInvoice();
    withTaxedLines($valid, [['1000.00', '80.00', '10.00']]);
    $issue = app(IssueEInvoiceCreditNote::class);

    $part = $issue($manager, $property, $valid->id, BigDecimal::of('540.00'), false);
    $subtotal = $part->document_snapshot['Invoice'][0]['InvoiceLine'][0]['TaxTotal'][0]['TaxSubtotal'][0];
    expect($part->total_amount)->toBe('540.00')
        ->and($part->tax_amount)->toBe('40.00')
        ->and($subtotal['TaxCategory'][0]['ID'][0]['_'])->toBe('02')
        ->and($subtotal['TaxCategory'][0]['Percent'][0]['_'])->toEqual(8);

    expect(fn () => $issue($manager, $property, $valid->id, BigDecimal::of('541.00'), false))
        ->toThrow(ActionRefused::class, 'at most RM 540.00. Tourism tax and other levies come off only when you credit the whole RM 550.00');

    $whole = $issue($manager, $property, $valid->id, BigDecimal::of('550.00'), true);
    expect($whole->total_amount)->toBe('550.00')
        ->and($whole->tax_amount)->toBe('50.00');
    expect(fn () => $issue($manager, $property, $valid->id, BigDecimal::of('0.01'), false))->toThrow(ActionRefused::class, 'RM 0.00');
});

it('splits a part credit over taxed and untaxed charges so the parts add up to the sen', function (): void {
    [$property, $manager, $valid] = validEInvoice();
    withTaxedLines($valid, [['333.33', '26.67', null], ['100.00', null, null]]);

    $note = app(IssueEInvoiceCreditNote::class)($manager, $property, $valid->id, BigDecimal::of('100.00'), false);
    $lines = $note->document_snapshot['Invoice'][0]['InvoiceLine'];

    expect($note->total_amount)->toBe('100.00')
        ->and($note->tax_amount)->toBe('5.80')
        ->and($lines[0]['LineExtensionAmount'][0]['_'])->toEqual(72.46)
        ->and($lines[1]['LineExtensionAmount'][0]['_'])->toEqual(21.74);
});
