<?php

declare(strict_types=1);

namespace App\Http\Resources\Booking;

use App\Models\Property\Property;
use Brick\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read array{property: Property, lowestPrice: Money} $resource
 */
final class BookingSearchResultResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{property: Property, lowestPrice: Money} $row */
        $row = $this->resource;

        return [
            'code' => $row['property']->code,
            'slug' => $row['property']->slug,
            'name' => $row['property']->name,
            'city' => $row['property']->city,
            'currency' => $row['lowestPrice']->getCurrency()->getCurrencyCode(),
            'lowest_price' => (string) $row['lowestPrice']->getAmount(),
        ];
    }
}
