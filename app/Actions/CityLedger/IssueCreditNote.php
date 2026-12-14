<?php

declare(strict_types=1);

namespace App\Actions\CityLedger;

use App\Enums\BusinessDates\DocumentType;
use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Models\CityLedger\ArInvoice;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\BusinessDates\NextDocumentNumber;
use App\Services\CityLedger\ArDocumentSnapshot;
use App\Services\CityLedger\ArInvoiceBalance;
use App\Services\CityLedger\ArInvoiceResult;
use App\Services\Folio\OpenBusinessDate;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Corrects an AR invoice with a linked negative credit note for a positive amount and a reason. The note takes the
 * CreditNote sequence, is issued on the property's business date and is settled at once. The invoice closes itself
 * when nothing is left. The folio stays closed: use a void and reopen to redo it.
 */
final class IssueCreditNote
{
    public function __construct(
        private OpenBusinessDate $businessDate,
        private NextDocumentNumber $nextDocumentNumber,
        private ArInvoiceBalance $arInvoiceBalance,
        private ArDocumentSnapshot $snapshot,
    ) {}

    public function __invoke(User $actor, ArInvoice $invoice, string $amount, string $reason): ArInvoiceResult
    {
        return DB::transaction(function () use ($actor, $invoice, $amount, $reason): ArInvoiceResult {
            $locked = ArInvoice::query()->where('property_id', $invoice->property_id)->lockForUpdate()->findOrFail($invoice->id);

            if ($locked->type !== ArInvoiceType::Invoice || $locked->status === ArInvoiceStatus::Void) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_NOT_AN_OPEN_INVOICE);
            }

            if (preg_match('/^\d+(\.\d{1,2})?$/', $amount) !== 1 || BigDecimal::of($amount)->isNegativeOrZero()) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_AMOUNT_INVALID);
            }

            $trimmed = trim($reason);

            if ($trimmed === '') {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_REASON_REQUIRED);
            }

            $balance = $this->arInvoiceBalance->forInvoice($locked);

            if (BigDecimal::of($amount)->isGreaterThan($balance)) {
                return ArInvoiceResult::refused(
                    ArInvoiceResult::REFUSAL_CREDIT_EXCEEDS_BALANCE,
                    $this->arInvoiceBalance->activeReceiptNumbers($locked),
                );
            }

            $issuedOn = $this->businessDate->lockForProperty($locked->property_id);

            if ($issuedOn === null) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $company = $locked->company()->firstOrFail();

            $note = new ArInvoice([
                'company_id' => $locked->company_id,
                'credit_for_invoice_id' => $locked->id,
                'type' => ArInvoiceType::CreditNote,
                'number' => ($this->nextDocumentNumber)($locked->property, DocumentType::CreditNote)->reference,
                'issued_on' => $issuedOn,
                'amount' => (string) BigDecimal::of($amount)->negated()->toScale(2),
                'reason' => $trimmed,
                'status' => ArInvoiceStatus::Settled,
                'created_by' => $actor->id,
                'document' => $this->snapshot->take($locked->property, $company),
            ]);
            $note->property_id = $locked->property_id;
            $note->save();

            if (BigDecimal::of($this->arInvoiceBalance->forInvoice($locked))->isZero()) {
                $locked->status = ArInvoiceStatus::Settled;
                $locked->save();
            }

            activity()
                ->performedOn($company)
                ->causedBy($actor)
                ->event('ar_invoice.credit_note_issued')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'ar_invoice_id' => $locked->id,
                    'credit_note_id' => $note->id,
                    'number' => $note->number,
                    'amount' => $note->amount,
                    'reason' => $note->reason,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('City ledger credit note issued');

            return ArInvoiceResult::done($note);
        });
    }
}
