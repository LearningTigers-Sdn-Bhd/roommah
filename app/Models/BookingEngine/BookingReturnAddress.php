<?php

declare(strict_types=1);

namespace App\Models\BookingEngine;

use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\BookingEngine\BookingReturnAddressFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A page on the owner's website that a guest may return to after Curlec's checkout, in API only mode.
 *
 * @property int $id
 * @property int $property_id
 * @property string $url
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['url'])]
final class BookingReturnAddress extends Model
{
    /** @use HasFactory<BookingReturnAddressFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
