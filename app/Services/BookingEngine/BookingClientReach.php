<?php

declare(strict_types=1);

namespace App\Services\BookingEngine;

use App\Enums\BookingEngine\BookingClientType;
use App\Enums\BookingEngine\BookingEngineMode;
use App\Features\BookingEngine;
use App\Models\BookingEngine\BookingClient;
use App\Models\BookingEngine\PropertyBookingSite;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Laravel\Pennant\Feature;

/**
 * Which properties a booking client can reach. A property must not be suspended, must have the Booking engine flag on,
 * and must be a published microsite or an API only site of the client's own property.
 */
final class BookingClientReach
{
    /**
     * @return Collection<int, Property>
     */
    public function properties(BookingClient $client): Collection
    {
        $properties = $this->query($client)->orderBy('name')->get();

        if ($properties->isEmpty()) {
            return collect();
        }

        Feature::for($properties->all())->load([BookingEngine::class]);

        return $properties->filter(static fn (Property $property): bool => Feature::for($property)->active(BookingEngine::class))->values();
    }

    public function propertyByCode(BookingClient $client, string $code): ?Property
    {
        return $this->active($this->query($client)->where('code', mb_strtoupper($code))->first());
    }

    public function propertyBySlug(BookingClient $client, string $slug): ?Property
    {
        return $this->active($this->query($client)->where('slug', mb_strtolower($slug))->first());
    }

    /**
     * @return Builder<Property>
     */
    private function query(BookingClient $client): Builder
    {
        $query = Property::query()->whereNull('suspended_at');

        return match ($client->type) {
            BookingClientType::Microsite => $query->whereIn('properties.id', PropertyBookingSite::query()
                ->select('property_id')
                ->where('mode', BookingEngineMode::Microsite->value)
                ->whereNotNull('published_at')),
            BookingClientType::ApiOnly => $query->whereKey($client->property_id)->whereIn('properties.id', PropertyBookingSite::query()
                ->select('property_id')
                ->whereNotNull('published_at')
                ->where('mode', BookingEngineMode::ApiOnly->value)),
        };
    }

    private function active(?Property $property): ?Property
    {
        return $property !== null && Feature::for($property)->active(BookingEngine::class) ? $property : null;
    }
}
