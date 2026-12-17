<?php

declare(strict_types=1);

namespace App\Features;

use App\Models\EInvoice\PropertyEInvoiceSetting;
use App\Models\Property\Property;
use Laravel\Pennant\Attributes\Name;

#[Name('e-invoicing')]
final class EInvoicing
{
    public function resolve(Property $property): bool
    {
        // Keep access for properties that configured MyInvois before the flag existed.
        return PropertyEInvoiceSetting::query()->where('property_id', $property->id)->exists();
    }
}
