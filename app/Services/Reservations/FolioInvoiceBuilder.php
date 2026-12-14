<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Catalogues\TransactionKind;
use App\Models\Catalogues\Tax;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Property\PrintSetting;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Builds the exact ledger-backed view data for a closed folio's invoice PDF.
 * Amounts are derived directly from immutable folio_lines and FolioPaymentRows.
 */
final class FolioInvoiceBuilder
{
    public function __construct(private FolioPaymentRows $paymentRows) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Property $property, ?Reservation $reservation, Folio $folio): array
    {
        $property->loadMissing('settings');
        $reservation?->loadMissing(['booker', 'company']);
        $folio->loadMissing(['payerGuest', 'payerCompany', 'event']);

        $print = PrintSetting::forProperty($property);
        $currency = $property->settings->currency ?? '';
        $timeZone = $property->settings->time_zone ?? (string) config('app.timezone');

        /** @var EloquentCollection<int, FolioLine> $lines */
        $lines = FolioLine::query()
            ->where('property_id', $property->id)
            ->where('folio_id', $folio->id)
            ->with('transactionCode:id,name,kind')
            ->orderBy('service_date')
            ->orderBy('id')
            ->get();

        $nonPaymentLines = $lines->filter(
            static fn (FolioLine $line): bool => $line->kind !== TransactionKind::Payment,
        )->values();

        $cancelledIds = $this->cancelledPairIds($nonPaymentLines);
        $chargesTotal = BigDecimal::zero();
        $chargeRows = [];
        $taxTotals = [];

        foreach ($nonPaymentLines as $line) {
            $chargesTotal = $chargesTotal->plus((string) $line->amount);

            if (isset($cancelledIds[$line->id])) {
                continue;
            }

            $chargeRows[] = [
                'date' => $line->service_date->toDateString(),
                'description' => $line->description,
                'kind' => $line->kind->value,
                'amount' => (string) $line->amount,
            ];

            if ($line->kind === TransactionKind::Tax) {
                $taxName = $line->transactionCode->name;
                $taxTotals[$taxName] = ($taxTotals[$taxName] ?? BigDecimal::zero())->plus((string) $line->amount);
            }
        }

        $paymentSummary = $this->paymentRows->for(
            $property->id,
            collect([$folio->id => $folio]),
            $reservation?->company?->name,
        );

        $balance = $chargesTotal->minus($paymentSummary['paid'])->minus($paymentSummary['billed']);
        $taxBreakdown = [];

        foreach ($taxTotals as $name => $amount) {
            if (! $amount->isZero()) {
                $taxBreakdown[] = ['name' => $name, 'amount' => (string) $amount->toScale(2)];
            }
        }

        return [
            'invoiceNumber' => (string) $folio->invoice_number,
            'folioNumber' => $folio->number,
            'closedAt' => ($folio->closed_at ?? now())->setTimezone($timeZone)->format('j M Y'),
            'referenceLabel' => $reservation === null ? __('Event') : __('Reservation'),
            'reservationReference' => $reservation?->reference ?? $folio->event?->number,
            'externalReference' => $reservation?->external_reference,
            'billTo' => $this->billTo($folio, $reservation),
            'currency' => $currency,
            'property' => $this->propertyHeader($property, $print),
            'style' => [
                'fontFamily' => $print->font->cssFamily(),
                'fontSize' => $print->font_size->cssSize(),
                'tableStyle' => $print->table_style->value,
            ],
            'charges' => $chargeRows,
            'taxBreakdown' => $print->tax_breakdown ? $taxBreakdown : [],
            'chargesTotal' => (string) $chargesTotal->toScale(2),
            'payments' => $paymentSummary['rows'],
            'paid' => $paymentSummary['paid'],
            'billed' => $paymentSummary['billed'],
            'balance' => (string) $balance->toScale(2),
            'footerText' => $print->footer_text,
            'bankDetails' => $print->bank_details,
            'showSignatureLines' => $print->show_signature_lines,
        ];
    }

    /**
     * @param  EloquentCollection<int, FolioLine>  $lines
     * @return array<int, true>
     */
    private function cancelledPairIds(EloquentCollection $lines): array
    {
        $byId = $lines->keyBy('id');
        $cancelled = [];

        foreach ($lines as $line) {
            if ($line->reversal_of_id === null) {
                continue;
            }

            /** @var FolioLine|null $original */
            $original = $byId->get($line->reversal_of_id);

            if ($original instanceof FolioLine
                && BigDecimal::of((string) $original->amount)->plus((string) $line->amount)->isZero()) {
                $cancelled[$original->id] = true;
                $cancelled[$line->id] = true;
            }
        }

        return $cancelled;
    }

    private function billTo(Folio $folio, ?Reservation $reservation): string
    {
        if ($folio->payerCompany !== null) {
            return $folio->payerCompany->name;
        }

        if ($folio->payerGuest !== null) {
            return $folio->payerGuest->full_name;
        }

        return $reservation?->booker->full_name ?? '';
    }

    /**
     * @return array{name: string, address: string|null, contact: string|null, registration_number: string|null, tin: string|null, tax_numbers: list<array{name: string, registration_number: string}>}
     */
    private function propertyHeader(Property $property, PrintSetting $print): array
    {
        $addressParts = array_filter([
            $property->address_line1,
            $property->address_line2,
            trim(($property->postal_code ?? '').' '.($property->city ?? '')),
        ], static fn (?string $part): bool => $part !== null && trim($part) !== '');

        $contactParts = array_filter([$property->contact_phone, $property->contact_email]);
        $taxNumbers = [];

        /** @var Tax $tax */
        foreach ($print->taxes as $tax) {
            if (filled($tax->registration_number)) {
                $taxNumbers[] = [
                    'name' => $tax->name,
                    'registration_number' => (string) $tax->registration_number,
                ];
            }
        }

        return [
            'name' => $property->legal_name ?: $property->name,
            'address' => $print->show_address && $addressParts !== [] ? implode(', ', $addressParts) : null,
            'contact' => $print->show_contact && $contactParts !== [] ? implode(' · ', $contactParts) : null,
            'registration_number' => $print->show_registration_number ? $property->registration_number : null,
            'tin' => $print->show_tin ? $property->tin : null,
            'tax_numbers' => $taxNumbers,
        ];
    }
}
