<?php

declare(strict_types=1);

namespace App\Services\Onboarding;

use App\Data\Onboarding\AdminSearchHit;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Services\Property\PropertyDirectory;
use Illuminate\Support\Str;

final class AdminDashboardSearch
{
    public function __construct(private readonly PropertyDirectory $properties) {}

    /** @return list<AdminSearchHit> */
    public function __invoke(string $search): array
    {
        $hits = $this->properties->suggest(trim($search))->map(static fn (Property $property): AdminSearchHit => new AdminSearchHit(
            'property', $property->name, $property->code, $property->name,
            route('admin.properties.show', $property, absolute: false),
        ))->all();

        $reference = Str::upper(trim($search));
        if (preg_match('/\A[A-Z0-9][A-Z0-9-]{4,39}\z/', $reference) !== 1) {
            return array_values($hits);
        }

        $bookings = Reservation::query()->where(static fn ($query) => $query
            ->where('reference', $reference)->orWhere('short_code', $reference))
            ->with('property:id,code,name')->latest('id')->limit(5)->get(['id', 'property_id', 'reference']);

        foreach ($bookings as $booking) {
            $property = $booking->property;
            $hits[] = new AdminSearchHit('reservation', $booking->reference, $property->code, $property->name,
                route('admin.properties.show', ['property' => $property->code, 'manage' => 'support'], absolute: false));
        }

        return array_values($hits);
    }
}
