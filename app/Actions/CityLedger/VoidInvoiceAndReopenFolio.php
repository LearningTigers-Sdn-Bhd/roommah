<?php

declare(strict_types=1);

namespace App\Actions\CityLedger;

use App\Actions\Folio\ReopenFolio;
use App\Actions\Folio\ReverseLine;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Folio\FolioStatus;
use App\Models\CityLedger\ArInvoice;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\CityLedger\ArInvoiceResult;
use App\Services\CityLedger\ArInvoiceVoidCheck;
use App\Services\Folio\OpenBusinessDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Corrects a settled folio that must be redone: voids the invoice, reverses the city ledger line on the business
 * date and reopens the folio. History stays; the folio can be settled again with a fresh number. Refused while
 * the invoice has live credit notes or active allocations.
 */
final class VoidInvoiceAndReopenFolio
{
    public function __construct(
        private VoidArInvoice $voidArInvoice,
        private ArInvoiceVoidCheck $voidCheck,
        private OpenBusinessDate $openBusinessDate,
        private ReopenFolio $reopenFolio,
        private ReverseLine $reverseLine,
    ) {}

    public function __invoke(User $actor, ArInvoice $invoice): ArInvoiceResult
    {
        return DB::transaction(function () use ($actor, $invoice): ArInvoiceResult {
            $locked = ArInvoice::query()->where('property_id', $invoice->property_id)->lockForUpdate()->findOrFail($invoice->id);
            $blocked = $this->voidCheck->blockedBy($locked);

            if ($blocked !== null) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_INVOICE_NOT_VOIDABLE, [$blocked]);
            }

            if ($locked->folio_id === null) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_FOLIO_NOT_OPEN);
            }

            $folio = Folio::query()->where('property_id', $locked->property_id)->lockForUpdate()->findOrFail($locked->folio_id);

            if ($folio->status !== FolioStatus::Closed) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_FOLIO_NOT_OPEN);
            }

            // Before the void: the reversal needs an open business date to post on.
            $businessDate = $this->openBusinessDate->lockForProperty($folio->property_id);

            if ($businessDate === null) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $voided = ($this->voidArInvoice)($actor, $locked);

            if ($voided->isRefused()) {
                return $voided;
            }

            $this->reverseLine->post($actor, $this->settlementLine($folio), $businessDate->toDateString());
            $reopened = ($this->reopenFolio)($actor, $folio);

            if ($reopened->isRefused()) {
                throw new RuntimeException('A folio without a live invoice must reopen: '.$reopened->refusal);
            }

            activity()
                ->performedOn($folio)
                ->causedBy($actor)
                ->event('ar_invoice.voided_and_folio_reopened')
                ->withProperties([
                    'property_id' => $folio->property_id,
                    'folio_id' => $folio->id,
                    'ar_invoice_id' => $locked->id,
                    'number' => $locked->number,
                ])
                ->tap(static function (Activity $activity) use ($folio): void {
                    $activity->property_id = $folio->property_id;
                })
                ->log('City ledger invoice voided and folio reopened');

            return ArInvoiceResult::done($locked);
        });
    }

    /**
     * The city ledger line of the settlement being undone: the one not reversed yet.
     */
    private function settlementLine(Folio $folio): FolioLine
    {
        return FolioLine::query()
            ->where('property_id', $folio->property_id)
            ->where('folio_id', $folio->id)
            ->whereNull('reversal_of_id')
            ->whereDoesntHave('reversal')
            ->whereHas('transactionCode', static fn (Builder $code) => $code->where('system_key', SystemTransactionCode::DirectBillPayment->value))
            ->latest('id')
            ->firstOrFail();
    }
}
