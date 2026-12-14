<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\Property\PrintSetting;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;
use InvalidArgumentException;

/**
 * Builds the ledger-backed view data for a payment receipt PDF.
 * Refuses refunds and payments without an issued receipt number.
 */
final class PaymentReceiptBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function build(Property $property, Payment $payment): array
    {
        if ($payment->refund_of_id !== null || $payment->receipt_number === null) {
            throw new InvalidArgumentException('A refund does not have a payment receipt.');
        }

        $property->loadMissing('settings');
        $payment->loadMissing([
            'folio.reservation.booker',
            'folio.event',
            'folio.payerGuest',
            'folio.payerCompany',
            'paymentMethod',
            'receiver',
            'folioLine',
            'surchargeLine.children',
        ]);

        $print = PrintSetting::forProperty($property);
        $folio = $payment->folio;
        $currency = $property->settings->currency ?? '';
        $timeZone = $property->settings->time_zone ?? (string) config('app.timezone');

        [$surcharge, $surchargeTax] = $this->surchargeAmounts($payment->surchargeLine);
        $amountPaid = BigDecimal::of((string) $payment->amount)
            ->minus($surcharge ?? '0')
            ->minus($surchargeTax ?? '0');

        $payerName = $folio->payerCompany->name
            ?? $folio->payerGuest->full_name
            ?? $folio->reservation?->booker->full_name
            ?? '';

        return [
            'receiptNumber' => $payment->receipt_number,
            'postingDate' => $payment->folioLine->posting_date->format('j M Y'),
            'receivedAt' => $payment->received_at->setTimezone($timeZone)->format('j M Y, H:i'),
            'receivedOn' => $payment->received_on->isSameDay($payment->folioLine->posting_date)
                ? null
                : $payment->received_on->format('j M Y'),
            'payerName' => $payerName,
            'referenceLabel' => $folio->reservation_id === null ? __('Event') : __('Reservation'),
            'reservationReference' => $folio->reservation?->reference ?? $folio->event?->number,
            'folioNumber' => $folio->number,
            'method' => $payment->paymentMethod->name,
            'reference' => $payment->reference,
            'purpose' => $payment->purpose->label(),
            'currency' => $currency,
            'amountPaid' => (string) $amountPaid->toScale(2),
            'surcharge' => $surcharge,
            'surchargeTax' => $surchargeTax,
            'total' => (string) $payment->amount,
            'receivedBy' => $payment->receiver->name ?? __('System'),
            'notes' => $payment->notes,
            'propertyName' => $property->legal_name ?: $property->name,
            'footerText' => $print->footer_text,
            'style' => [
                'fontFamily' => $print->font->cssFamily(),
                'fontSize' => $print->font_size->cssSize(),
                'tableStyle' => $print->table_style->value,
            ],
        ];
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function surchargeAmounts(?FolioLine $surchargeLine): array
    {
        if (! $surchargeLine instanceof FolioLine) {
            return [null, null];
        }

        $tax = $surchargeLine->children->reduce(
            static fn (BigDecimal $sum, FolioLine $child): BigDecimal => $sum->plus((string) $child->amount),
            BigDecimal::zero(),
        );

        return [(string) $surchargeLine->amount, (string) $tax->toScale(2)];
    }
}
