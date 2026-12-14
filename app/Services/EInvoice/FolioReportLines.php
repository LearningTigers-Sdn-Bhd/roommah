<?php

declare(strict_types=1);

namespace App\Services\EInvoice;

use App\Data\EInvoice\EInvoiceLine;
use App\Data\EInvoice\EInvoiceTax;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\EInvoice\LhdnTaxType;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Services\Folio\LineTaxes;
use Brick\Math\BigDecimal;

/**
 * The lines a folio reports: its charges and adjustments that were not reversed, each with its live taxes.
 * A reversal is always on the folio of the line it reverses, so it never adds a second line.
 */
final class FolioReportLines
{
    public function __construct(private readonly LineTaxes $lineTaxes) {}

    /** @return list<EInvoiceLine> */
    public function for(Folio $folio): array
    {
        $charges = FolioLine::query()->where('property_id', $folio->property_id)->where('folio_id', $folio->id)
            ->whereIn('kind', [TransactionKind::Charge, TransactionKind::Adjustment])
            ->whereNull('parent_line_id')->whereNull('reversal_of_id')->whereDoesntHave('reversal')
            ->orderBy('id')->get();

        $lines = [];
        foreach ($charges as $charge) {
            $taxes = [];
            foreach ($this->lineTaxes->liveTaxLines($charge) as $taxLine) {
                $tax = $this->lineTaxes->taxOf($taxLine, $folio->property_id);
                $type = LhdnTaxType::for($tax);
                $taxes[] = new EInvoiceTax(
                    $type->value,
                    $type->carriesRate($tax) ? BigDecimal::of((string) $tax?->rate) : null,
                    BigDecimal::of((string) $charge->amount),
                    BigDecimal::of((string) $taxLine->amount),
                );
            }

            $lines[] = new EInvoiceLine((string) ($charge->description ?: 'Hotel charge'), BigDecimal::of((string) $charge->amount), $taxes);
        }

        return $lines;
    }
}
