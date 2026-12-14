<?php

declare(strict_types=1);

use App\Actions\EInvoice\CancelEInvoice;
use App\Actions\EInvoice\IssueEInvoiceCreditNote;
use App\Actions\EInvoice\RefreshEInvoiceStatus;
use App\Actions\EInvoice\SubmitFolioEInvoice;
use App\Enums\EInvoice\EInvoiceStatus;
use App\Exceptions\ActionRefused;
use App\Integrations\MyInvois\FakeMyInvoisGateway;
use App\Models\EInvoice\EInvoiceSubmission;
use App\Models\EInvoice\PropertyEInvoiceSetting;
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

it('refuses a credit note on a stay with tax until the SST split is built', function (): void {
    [$property, $manager, $valid] = validEInvoice();
    $valid->update(['tax_amount' => '80.00']);

    expect(fn () => app(IssueEInvoiceCreditNote::class)($manager, $property, $valid->id, BigDecimal::of('10.00'), false))
        ->toThrow(ActionRefused::class, 'tax');
});
