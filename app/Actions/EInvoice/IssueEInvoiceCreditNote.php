<?php

declare(strict_types=1);

namespace App\Actions\EInvoice;

use App\Enums\EInvoice\EInvoiceScope;
use App\Enums\EInvoice\EInvoiceStatus;
use App\Enums\EInvoice\EInvoiceType;
use App\Exceptions\ActionRefused;
use App\Models\EInvoice\EInvoiceSubmission;
use App\Models\EInvoice\PropertyEInvoiceSetting;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\EInvoice\CreditNoteSplit;
use App\Services\EInvoice\DocumentEncoder;
use App\Services\EInvoice\EInvoiceDocumentBuilder;
use App\Services\EInvoice\SupplierDetails;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * A credit or refund note against a valid folio e-invoice. Together the notes cannot take off more than the
 * e-invoice's total. Notes on a stay with tax are refused for now: they need the SST split, which is not built.
 */
final class IssueEInvoiceCreditNote
{
    public function __construct(
        private readonly EInvoiceDocumentBuilder $builder,
        private readonly DocumentEncoder $encoder,
        private readonly SupplierDetails $supplier,
        private readonly SendEInvoiceDocument $send,
        private readonly CreditNoteSplit $split,
    ) {}

    public function __invoke(User $actor, Property $property, int $originalId, BigDecimal $amount, bool $refund): EInvoiceSubmission
    {
        if ($amount->isLessThanOrEqualTo(0)) {
            throw ActionRefused::because(__('The credit must be more than zero.'), 'amount_invalid');
        }

        [$settings, $record] = DB::transaction(fn (): array => $this->reserve($actor, $property, $originalId, $amount, $refund));

        return ($this->send)($settings, $record);
    }

    /** @return array{PropertyEInvoiceSetting, EInvoiceSubmission} */
    private function reserve(User $actor, Property $property, int $originalId, BigDecimal $amount, bool $refund): array
    {
        $settings = PropertyEInvoiceSetting::query()->where('property_id', $property->id)->lockForUpdate()->firstOrFail();
        $original = EInvoiceSubmission::query()->where('property_id', $property->id)->whereKey($originalId)->lockForUpdate()->firstOrFail();

        if ($original->scope !== EInvoiceScope::Folio || $original->status !== EInvoiceStatus::Valid) {
            throw ActionRefused::because(__('Only a valid folio e-invoice can be credited.'), 'not_valid');
        }

        $remaining = $this->split->remaining($original);
        $lines = $this->split->lines($remaining, $amount, __('Credit against :number', ['number' => $original->document_number]));
        if ($lines === null) {
            throw $this->overCredit($remaining);
        }

        $count = EInvoiceSubmission::query()->where('original_submission_id', $original->id)->count() + 1;
        $number = $original->document_number.'-CN'.$count;
        $type = $refund ? EInvoiceType::RefundNote : EInvoiceType::CreditNote;
        $built = $this->builder->build(
            $number,
            $type,
            now(),
            $this->supplier->from($settings),
            (array) $original->buyer_snapshot,
            $lines,
            ['uuid' => (string) $original->lhdn_uuid, 'code_number' => (string) $original->document_number],
        );

        $record = EInvoiceSubmission::query()->create([
            'property_id' => $property->id,
            'scope' => EInvoiceScope::CreditNote,
            'type' => $type,
            'status' => EInvoiceStatus::Pending,
            'submission_key' => 'credit:'.$original->id.':'.$count,
            'document_number' => $number,
            'original_submission_id' => $original->id,
            'company_id' => $original->company_id,
            'created_by' => $actor->id,
            'document_hash' => $this->encoder->encode($built['payload'], $number)['documentHash'],
            'total_amount' => (string) $built['total'],
            'tax_amount' => (string) $built['tax'],
            'currency' => 'MYR',
            'document_snapshot' => $built['payload'],
            'buyer_snapshot' => $original->buyer_snapshot,
            'sent_at' => now(),
        ]);

        return [$settings, $record];
    }

    /** @param  array{sst: array<string, mixed>, untaxed: BigDecimal, levies: array<string, BigDecimal>}  $remaining */
    private function overCredit(array $remaining): ActionRefused
    {
        $creditable = (string) $this->split->creditable($remaining);
        $levies = $this->split->levies($remaining);
        if ($levies->isZero()) {
            return ActionRefused::because(__('The credit can be at most RM :amount, what is left on this e-invoice.', ['amount' => $creditable]), 'over_credit');
        }

        return ActionRefused::because(__('A part credit can be at most RM :amount. Tourism tax and other levies come off only when you credit the whole RM :whole.', [
            'amount' => $creditable,
            'whole' => (string) $this->split->creditable($remaining)->plus($levies),
        ]), 'over_credit');
    }
}
