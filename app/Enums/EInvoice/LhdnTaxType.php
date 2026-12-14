<?php

declare(strict_types=1);

namespace App\Enums\EInvoice;

use App\Enums\Catalogues\TaxRateType;
use App\Models\Catalogues\Tax;

/** LHDN tax type codes for the taxes a hotel charges. Any other tax is reported as not applicable. */
enum LhdnTaxType: string
{
    case ServiceTax = '02';
    case TourismTax = '03';
    case NotApplicable = '06';

    public static function for(?Tax $tax): self
    {
        return match ($tax?->code) {
            'SST' => self::ServiceTax,
            'TTX' => self::TourismTax,
            default => self::NotApplicable,
        };
    }

    /** Only a percentage tax has a rate on the document. */
    public function carriesRate(?Tax $tax): bool
    {
        return $this === self::ServiceTax && $tax?->rate_type === TaxRateType::Percent;
    }
}
