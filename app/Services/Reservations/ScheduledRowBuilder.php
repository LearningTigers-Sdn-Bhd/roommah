<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Folio\FolioRowData;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioRowTag;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use App\Models\Reservations\UnitAddOn;
use App\Services\Catalogues\TaxCalculationResult;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Folio\QuotedCharge;
use Brick\Money\Money;
use Illuminate\Support\Collection;

/**
 * Converts quoted scheduled charges and unposted add-ons into FolioRowData lists.
 */
final class ScheduledRowBuilder
{
    public function __construct(private TaxCalculator $taxCalculator) {}

    /**
     * @return list<FolioRowData>
     */
    public function chargeRows(QuotedCharge $charge, string $date, bool $overridden, ?string $label): array
    {
        $tags = $overridden ? [FolioRowTag::Scheduled, FolioRowTag::Overridden] : [FolioRowTag::Scheduled];
        $rows = [$this->row($charge->key, $date, $charge->description, 0, $label, $charge->lineAmount, $tags)];

        foreach ($charge->discounts as $discount) {
            $rows[] = $this->row($discount->key, $date, $discount->description, 1, $label, $discount->amount->negated(), [FolioRowTag::Scheduled]);
        }

        return [...$rows, ...$this->taxRows($charge->key, $date, $label, $charge->tax)];
    }

    /**
     * @param  Collection<int, Tax>  $propertyTaxes
     * @return array{rows: list<FolioRowData>, tax: TaxCalculationResult}
     */
    public function addOnRows(
        Property $property,
        Collection $propertyTaxes,
        UnitAddOn $addOn,
        TransactionCode $code,
        string $date,
        string $currency,
        ?string $nationality,
        ?string $label,
    ): array {
        $key = 'addon:'.$addOn->id;
        $entered = Money::of((string) $addOn->unit_amount, $currency)->multipliedBy($addOn->quantity);
        $applicable = $propertyTaxes->filter(static fn (Tax $t): bool => $t->applicableTransactionCodes->contains('id', $code->id));
        $tax = $this->taxCalculator->calculateWithTaxes($property, $applicable, $entered, (string) $addOn->quantity, $nationality);
        $name = $addOn->chargeItem->name.($addOn->quantity > 1 ? ' ×'.$addOn->quantity : '');
        $netAmount = $tax->isCalculated() && $tax->netAmount !== null ? $tax->netAmount : $entered;

        return [
            'rows' => [
                $this->row($key, $date, $name, 0, $label, $netAmount, [FolioRowTag::Scheduled]),
                ...$this->taxRows($key, $date, $label, $tax),
            ],
            'tax' => $tax,
        ];
    }

    /**
     * @return list<FolioRowData>
     */
    public function taxRows(string $key, string $date, ?string $label, TaxCalculationResult $tax): array
    {
        if (! $tax->isCalculated()) {
            return [];
        }

        return array_map(
            fn ($component): FolioRowData => $this->row($key.':tax:'.$component->taxId, $date, $component->name, 1, $label, $component->amount, [FolioRowTag::Scheduled]),
            $tax->taxes,
        );
    }

    /**
     * @param  list<FolioRowTag>  $tags
     */
    public function row(string $key, string $date, string $description, int $level, ?string $unit, Money $amount, array $tags): FolioRowData
    {
        $kind = match (true) {
            str_contains($key, ':tax:') => TransactionKind::Tax->value,
            str_ends_with($key, ':discount'), str_ends_with($key, ':stay-discount') => TransactionKind::Adjustment->value,
            default => TransactionKind::Charge->value,
        };

        return new FolioRowData(
            key: $key,
            state: 'scheduled',
            date: $date,
            description: $description,
            level: $level,
            unit: $unit,
            amount: (string) $amount->getAmount(),
            tags: array_map(static fn (FolioRowTag $tag): array => ['value' => $tag->value, 'label' => $tag->label(), 'tone' => $tag->tone()], $tags),
            kind: $kind,
        );
    }
}
