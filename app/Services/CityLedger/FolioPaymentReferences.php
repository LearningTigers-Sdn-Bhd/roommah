<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Enums\Payments\PaymentStatus;
use App\Models\CityLedger\ArPayment;
use App\Models\Companies\Company;
use App\Models\Payments\Payment;
use Illuminate\Database\Eloquent\Builder;

/**
 * Warns when a bank reference was already recorded, so the same money is not taken twice. It never blocks a
 * payment. Reads only.
 */
final class FolioPaymentReferences
{
    /**
     * @return list<string> One line per match, oldest first.
     */
    public function warnings(Company $company, string $reference): array
    {
        $reference = trim($reference);

        if ($reference === '') {
            return [];
        }

        $warnings = [];

        $folioPayments = Payment::query()
            ->where('status', PaymentStatus::Completed->value)
            ->whereNull('refund_of_id')
            ->whereRaw('lower(btrim(reference)) = ?', [mb_strtolower($reference)])
            ->whereHas('folio', static fn (Builder $folios) => $folios
                ->where('property_id', $company->property_id)
                ->where(static fn (Builder $paid) => $paid
                    ->where('payer_company_id', $company->id)
                    ->orWhereHas('reservation', static fn (Builder $reservations) => $reservations->where('company_id', $company->id))))
            ->with(['folio:id,number,reservation_id', 'folioLine:id,posting_date'])
            ->orderBy('id')
            ->limit(5)
            ->get();

        foreach ($folioPayments as $payment) {
            $warnings[] = __('Reference :reference was already recorded on folio :folio (receipt :receipt) on :date. Check it is not the same money.', [
                'reference' => $reference,
                'folio' => (string) $payment->folio?->number,
                'receipt' => (string) $payment->receipt_number,
                'date' => (string) $payment->folioLine?->posting_date?->format('d M'),
            ]);
        }

        $arPayments = ArPayment::query()
            ->where('property_id', $company->property_id)
            ->where('company_id', $company->id)
            ->whereNull('voided_at')
            ->whereRaw('lower(btrim(reference)) = ?', [mb_strtolower($reference)])
            ->orderBy('id')
            ->limit(5)
            ->get(['receipt_number', 'received_on']);

        foreach ($arPayments as $payment) {
            $warnings[] = __('Reference :reference was already recorded as city ledger payment :receipt on :date. Check it is not the same money.', [
                'reference' => $reference,
                'receipt' => $payment->receipt_number,
                'date' => $payment->received_on->format('d M'),
            ]);
        }

        return $warnings;
    }
}
