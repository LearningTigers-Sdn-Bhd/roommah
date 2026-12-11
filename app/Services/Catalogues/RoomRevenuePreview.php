<?php

declare(strict_types=1);

namespace App\Services\Catalogues;

use App\Models\Catalogues\Tax;
use App\Models\Property\Property;
use Brick\Money\Money;
use Illuminate\Support\Collection;
use InvalidArgumentException;

final class RoomRevenuePreview
{
    /** The room-night price the preview uses. */
    public const string SAMPLE_AMOUNT = '100';

    /** A nationality for the foreign guest sample. It is never the property's country. */
    private const string FOREIGN_NATIONALITY = 'SG';

    private const string FOREIGN_NATIONALITY_FOR_SINGAPORE = 'MY';

    public function __construct(
        private TaxCalculator $taxCalculator,
    ) {}

    /**
     * Calculate the chosen taxes on one sample room night, for a local and a foreign guest.
     *
     * @param  list<int>  $taxIds
     * @return array{sampleAmount: Money, localGuest: TaxCalculationResult, foreignGuest: TaxCalculationResult}
     */
    public function calculate(Property $property, array $taxIds): array
    {
        $taxes = $taxIds === []
            ? collect()
            : $property->taxes()->whereKey($taxIds)->get();

        return $this->calculateTaxes($property, $taxes);
    }

    /**
     * The same sample night for taxes that are already loaded.
     *
     * @param  Collection<int, Tax>  $taxes
     * @return array{sampleAmount: Money, localGuest: TaxCalculationResult, foreignGuest: TaxCalculationResult}
     */
    public function calculateTaxes(Property $property, Collection $taxes): array
    {
        if ($property->settings === null) {
            throw new InvalidArgumentException('The property settings must be loaded to calculate a preview.');
        }

        $sampleAmount = Money::of(self::SAMPLE_AMOUNT, $property->settings->currency);

        return [
            'sampleAmount' => $sampleAmount,
            'localGuest' => $this->taxCalculator->calculateWithTaxes($property, $taxes, $sampleAmount, '1', $property->country_code),
            'foreignGuest' => $this->taxCalculator->calculateWithTaxes($property, $taxes, $sampleAmount, '1', $this->foreignNationality($property)),
        ];
    }

    public function foreignNationality(Property $property): string
    {
        return mb_strtoupper((string) $property->country_code) === self::FOREIGN_NATIONALITY
            ? self::FOREIGN_NATIONALITY_FOR_SINGAPORE
            : self::FOREIGN_NATIONALITY;
    }
}
