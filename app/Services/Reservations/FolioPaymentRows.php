<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * Builds payment summary rows, paid total (net of refunds), and billed total for booking summaries and invoices.
 */
final class FolioPaymentRows
{
    /**
     * @param  Collection<int, Folio>  $folios  Non-voided folios keyed by id, with payerCompany loaded
     * @return array{rows: list<array{date: string, receipt_number: string|null, description: string, amount: string}>, paid: string, billed: string}
     */
    public function for(int $propertyId, Collection $folios, ?string $fallbackCompany): array
    {
        $ids = $folios->keys()->all();

        if ($ids === []) {
            return ['rows' => [], 'paid' => '0.00', 'billed' => '0.00'];
        }

        $lines = FolioLine::query()
            ->where('property_id', $propertyId)
            ->whereIn('folio_id', $ids)
            ->where('kind', TransactionKind::Payment->value)
            ->with('transactionCode:id,system_key')
            ->orderBy('service_date')
            ->orderBy('id')
            ->get();

        $payments = Payment::query()
            ->where('property_id', $propertyId)
            ->whereIn('folio_id', $ids)
            ->with('paymentMethod:id,name,type')
            ->get()
            ->keyBy('folio_line_id');

        $paid = BigDecimal::zero();
        $billed = BigDecimal::zero();
        $rows = [];

        foreach ($lines as $line) {
            /** @var Payment|null $payment */
            $payment = $payments->get($line->id);
            $date = $line->service_date->toDateString();

            if ($line->transactionCode->system_key === SystemTransactionCode::DirectBillPayment->value) {
                $billed = $billed->minus((string) $line->amount);
                $company = $folios->get($line->folio_id)?->payerCompany->name ?? $fallbackCompany;
                $rows[] = [
                    'date' => $date,
                    'receipt_number' => null,
                    'description' => $company === null ? $line->description : __('Billed to :company', ['company' => $company]),
                    'amount' => (string) $line->amount,
                ];

                continue;
            }

            $paid = $paid->minus((string) $line->amount);
            $method = $payment?->paymentMethod->name ?? $line->description;
            $rows[] = [
                'date' => $date,
                'receipt_number' => $payment?->receipt_number,
                'description' => $payment?->refund_of_id === null ? $method : __('Refund').' · '.$method,
                'amount' => (string) $line->amount,
            ];
        }

        return [
            'rows' => $rows,
            'paid' => (string) $paid->toScale(2),
            'billed' => (string) $billed->toScale(2),
        ];
    }
}
