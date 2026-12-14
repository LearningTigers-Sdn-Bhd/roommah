<?php

declare(strict_types=1);

namespace App\Http\Resources\Booking;

use App\Models\Property\Property;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class BookingListedPropertyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Property $property */
        $property = $this->resource;

        return [
            'code' => $property->code,
            'slug' => $property->slug,
            'name' => $property->name,
            'city' => $property->city,
        ];
    }
}
