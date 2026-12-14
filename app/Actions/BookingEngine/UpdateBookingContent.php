<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\BookingEngine\NearbyPlaceStatus;
use App\Exceptions\ActionRefused;
use App\Models\BookingEngine\NearbyPlace;
use App\Models\BookingEngine\PropertyFaq;
use App\Models\BookingEngine\PropertyInfoTopic;
use App\Models\BookingEngine\PropertyNearbyPlace;
use App\Models\BookingEngine\PropertyTransportDetail;
use App\Models\Property\Property;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class UpdateBookingContent
{
    /** @param array<string, mixed> $data */
    public function __invoke(Property $property, array $data): void
    {
        DB::transaction(function () use ($property, $data): void {
            Property::query()->lockForUpdate()->findOrFail($property->id);

            foreach (['faqs' => PropertyFaq::class, 'topics' => PropertyInfoTopic::class] as $key => $class) {
                foreach ($data[$key] ?? [] as $position => $entry) {
                    $row = isset($entry['id'])
                        ? $class::query()->where('property_id', $property->id)->findOrFail((int) $entry['id'])
                        : new $class;
                    $row->fill([...Arr::except($entry, 'id'), 'position' => $position]);
                    $row->property()->associate($property);
                    $row->save();
                }
            }

            $this->places($property, $data['nearby_places'] ?? []);

            if (isset($data['transport'])) {
                $transport = PropertyTransportDetail::query()->where('property_id', $property->id)->first() ?? new PropertyTransportDetail;
                $transport->fill($data['transport']);
                $transport->property()->associate($property);
                $transport->save();
            }

            activity()->performedOn($property)->log('booking-website.content-updated');
        });
    }

    /** @param list<array{id: int|string, active: bool, display_name?: string|null, description?: string|null}> $entries */
    private function places(Property $property, array $entries): void
    {
        $approved = NearbyPlace::query()->where('status', NearbyPlaceStatus::Approved)->whereKey(array_column($entries, 'id'))->pluck('id')->flip();

        foreach ($entries as $position => $entry) {
            if (! $approved->has((int) $entry['id'])) {
                throw ActionRefused::because(__('Choose an approved nearby place.'), 'place_not_found', 404);
            }

            $place = PropertyNearbyPlace::query()->where('property_id', $property->id)->firstOrNew(['nearby_place_id' => (int) $entry['id']]);
            $place->fill([...Arr::except($entry, 'id'), 'position' => $position]);
            $place->property()->associate($property);
            $place->save();
        }
    }
}
