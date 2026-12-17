<?php

declare(strict_types=1);

namespace App\Services\BookingEngine;

use App\Models\BookingEngine\NearbyPlace;
use App\Support\SearchPattern;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/** The shared nearby place list for platform admins, pending places first. */
final class NearbyPlaceDirectory
{
    /** @return LengthAwarePaginator<int, array{id: int, name: string, googleMapsUrl: string, latitude: string, longitude: string, status: string, statusLabel: string, propertyCount: int, suggestedBy: string|null}> */
    public function page(?string $search, ?string $status, int $perPage): LengthAwarePaginator
    {
        return $this->matching($search)
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->with('createdByProperty:id,code,name')
            ->withCount('properties')
            ->orderByRaw("case status when 'pending' then 0 when 'approved' then 1 else 2 end")
            ->orderByDesc('id')
            ->paginate($perPage)->withQueryString()
            ->through(static fn (NearbyPlace $place): array => [
                'id' => $place->id,
                'name' => $place->name,
                'googleMapsUrl' => $place->google_maps_url,
                'latitude' => $place->latitude,
                'longitude' => $place->longitude,
                'status' => $place->status->value,
                'statusLabel' => $place->status->label(),
                'propertyCount' => $place->properties_count,
                'suggestedBy' => $place->createdByProperty?->name,
            ]);
    }

    /** @return array<string, int> Counts before the status filter, keyed by status. */
    public function statusCounts(?string $search): array
    {
        return $this->matching($search)->toBase()->select('status')->selectRaw('count(*) as total')
            ->groupBy('status')->pluck('total', 'status')->map(static fn (mixed $total): int => (int) $total)->all();
    }

    /** @return Builder<NearbyPlace> */
    private function matching(?string $search): Builder
    {
        return NearbyPlace::query()->when($search, fn (Builder $query, string $term) => $query->where('name', 'ilike', SearchPattern::contains($term)));
    }
}
