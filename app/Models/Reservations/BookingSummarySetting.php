<?php

declare(strict_types=1);

namespace App\Models\Reservations;

use App\Enums\Reservations\BookingSummaryTitle;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property BookingSummaryTitle $title
 * @property bool $show_bill_to_address
 * @property bool $show_company_tax_numbers
 * @property bool $show_cancellation_policy
 * @property bool $show_payment_details
 */
#[Fillable([
    'title', 'show_bill_to_address', 'show_company_tax_numbers',
    'show_cancellation_policy', 'show_payment_details',
])]
final class BookingSummarySetting extends Model
{
    protected function casts(): array
    {
        return [
            'title' => BookingSummaryTitle::class,
            'show_bill_to_address' => 'boolean',
            'show_company_tax_numbers' => 'boolean',
            'show_cancellation_policy' => 'boolean',
            'show_payment_details' => 'boolean',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
