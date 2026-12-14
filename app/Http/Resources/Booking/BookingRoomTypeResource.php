<?php

declare(strict_types=1);

namespace App\Http\Resources\Booking;

use App\Models\Platform\Amenity;
use App\Models\Rooms\RoomType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class BookingRoomTypeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var RoomType $roomType */
        $roomType = $this->resource;

        return [
            'id' => $roomType->id,
            'name' => $roomType->name,
            'description' => $roomType->description,
            'sell_unit' => $roomType->sell_unit->value,
            'max_adults' => $roomType->max_adults,
            'max_children' => $roomType->max_children,
            'smoking_allowed' => $roomType->smoking_allowed,
            'pets_allowed' => $roomType->pets_allowed,
            'photos' => $roomType->getMedia('photos')->map(static fn ($media): array => [
                'id' => $media->id,
                'url' => $media->getUrl(),
            ])->all(),
            'amenities' => $roomType->amenities->map(static fn (Amenity $amenity): array => [
                'name' => $amenity->name,
                'category' => $amenity->category->name,
            ])->all(),
        ];
    }
}
