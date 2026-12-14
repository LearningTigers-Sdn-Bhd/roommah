<?php

declare(strict_types=1);

namespace App\Http\Resources\Booking;

use App\Enums\BookingEngine\NearbyPlaceStatus;
use App\Models\BookingEngine\PropertyFaq;
use App\Models\BookingEngine\PropertyInfoTopic;
use App\Models\BookingEngine\PropertyNearbyPlace;
use App\Models\BookingEngine\PropertyTransportDetail;
use App\Models\Platform\Amenity;
use App\Models\Property\Property;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The property's public content. Never folios, guests, staff data or commission. Related content is read here so the
 * property row stays a small model.
 */
final class BookingPropertyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Property $property */
        $property = $this->resource;
        $propertyId = $property->id;

        return [
            'code' => $property->code,
            'slug' => $property->slug,
            'name' => $property->name,
            'about' => $property->about,
            'address' => [
                'line1' => $property->address_line1,
                'line2' => $property->address_line2,
                'city' => $property->city,
                'state' => $property->state_code,
                'postal_code' => $property->postal_code,
                'country_code' => $property->country_code,
            ],
            'location' => [
                'latitude' => $property->latitude === null ? null : (float) $property->latitude,
                'longitude' => $property->longitude === null ? null : (float) $property->longitude,
                'google_maps_url' => $property->google_maps_url,
            ],
            'contact' => ['phone' => $property->contact_phone, 'email' => $property->contact_email],
            'check_in_time' => substr((string) $property->settings->check_in_time, 0, 5),
            'check_out_time' => substr((string) $property->settings->check_out_time, 0, 5),
            'photos' => $property->getMedia('photos')->map(static fn ($media): array => [
                'id' => $media->id,
                'url' => $media->getUrl(),
            ])->all(),
            'amenities' => $property->amenities->map(static fn (Amenity $amenity): array => [
                'name' => $amenity->name,
                'category' => $amenity->category->name,
            ])->all(),
            'nearby_places' => PropertyNearbyPlace::query()
                ->with('place')
                ->where('property_id', $propertyId)
                ->where('active', true)
                ->whereRelation('place', 'status', NearbyPlaceStatus::Approved->value)
                ->orderBy('position')
                ->orderBy('id')
                ->get()
                ->map(static function (PropertyNearbyPlace $row): array {
                    $place = $row->place;

                    return [
                        'name' => $place->nameFor($row->display_name),
                        'description' => $row->description,
                        'latitude' => (float) $place->latitude,
                        'longitude' => (float) $place->longitude,
                        'google_maps_url' => $place->google_maps_url,
                    ];
                })->all(),
            'faqs' => PropertyFaq::query()
                ->where('property_id', $propertyId)
                ->where('active', true)
                ->orderBy('position')
                ->orderBy('id')
                ->get(['topic', 'question', 'answer'])
                ->map(static fn (PropertyFaq $faq): array => [
                    'topic' => $faq->topic,
                    'question' => $faq->question,
                    'answer' => $faq->answer,
                ])->all(),
            'info_topics' => PropertyInfoTopic::query()
                ->where('property_id', $propertyId)
                ->where('active', true)
                ->orderBy('position')
                ->orderBy('id')
                ->get(['title', 'body'])
                ->map(static fn (PropertyInfoTopic $topic): array => ['title' => $topic->title, 'body' => $topic->body])
                ->all(),
            'transport' => $this->transport($propertyId),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function transport(int $propertyId): ?array
    {
        $transport = PropertyTransportDetail::query()->where('property_id', $propertyId)->first();

        return $transport === null ? null : [
            'directions' => $transport->directions,
            'airport_distance_km' => $transport->airport_distance_km,
            'airport_travel_minutes' => $transport->airport_travel_minutes,
            'station_distance_km' => $transport->station_distance_km,
            'station_travel_minutes' => $transport->station_travel_minutes,
            'city_centre_distance_km' => $transport->city_centre_distance_km,
            'city_centre_travel_minutes' => $transport->city_centre_travel_minutes,
            'nearest_transit_stop' => $transport->nearest_transit_stop,
            'airport_transfer_offered' => $transport->airport_transfer_offered,
            'airport_transfer_price' => $transport->airport_transfer_price,
            'airport_transfer_lead_hours' => $transport->airport_transfer_lead_hours,
            'pickup_point' => $transport->pickup_point,
            'shuttle_schedule' => $transport->shuttle_schedule,
            'parking_notes' => $transport->parking_notes,
            'transport_notes' => $transport->transport_notes,
        ];
    }
}
