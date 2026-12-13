<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Models\Payments\Payment;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Services\Payments\PaymentReceiptBuilder;
use App\Support\SafePdfFactory;
use Barryvdh\DomPDF\PDF;
use Illuminate\Database\Eloquent\Collection;

/**
 * Builds a deterministic multi-page PDF of payment receipts for a group check-out.
 * Strictly enforces property and reservation ownership and rejects refund records.
 */
final class GroupReceiptPdfBuilder
{
    public function __construct(
        private PaymentReceiptBuilder $paymentReceiptBuilder,
        private SafePdfFactory $pdfFactory,
    ) {}

    /**
     * Returns null when any requested payment ID is missing, belongs to another property or reservation,
     * is a refund, or has no receipt number.
     *
     * @param  list<int>  $paymentIds
     */
    public function build(Property $property, Reservation $reservation, array $paymentIds): ?PDF
    {
        $ids = array_values(array_unique($paymentIds));

        if ($ids === []) {
            return null;
        }

        /** @var Collection<int, Payment> $payments */
        $payments = Payment::query()
            ->where('property_id', $property->id)
            ->whereIn('id', $ids)
            ->whereNull('refund_of_id')
            ->whereNotNull('receipt_number')
            ->whereHas('folio', static fn ($q) => $q
                ->where('property_id', $property->id)
                ->where('reservation_id', $reservation->id))
            ->orderBy('id')
            ->get();

        if ($payments->count() !== count($ids)) {
            return null;
        }

        $receipts = $payments
            ->map(fn (Payment $payment): array => $this->paymentReceiptBuilder->build($property, $payment))
            ->all();

        return $this->pdfFactory->fromView('pdf.group-receipts', ['receipts' => $receipts]);
    }
}
