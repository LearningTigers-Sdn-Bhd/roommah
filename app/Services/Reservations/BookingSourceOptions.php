<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;

/**
 * Lists active booking sources for a property, filtered for booking form selection.
 */
final class BookingSourceOptions
{
    /**
     * @return list<array{id: int, name: string, type: string, requires_external_reference: bool, requires_company: bool, is_walk_in: bool}>
     */
    public function forBooking(Property $property, bool $walkIn = false, bool $canUseCompany = true): array
    {
        $sources = BookingSource::query()
            ->where('property_id', $property->id)
            ->active()
            ->ordered()
            ->get();

        $allowed = $sources->filter(static function (BookingSource $source) use ($walkIn, $canUseCompany): bool {
            if ($source->type->isBookingEngine()) {
                return false;
            }

            if ($walkIn) {
                return $source->type->isWalkIn();
            }

            if ($source->type->isWalkIn()) {
                return false;
            }

            if ($source->type->requiresCompany() && ! $canUseCompany) {
                return false;
            }

            return true;
        });

        return array_values($allowed
            ->sortBy(static fn (BookingSource $source): array => [$source->type->listOrder(), $source->sort_order, $source->id])
            ->map(static fn (BookingSource $source): array => [
                'id' => $source->id,
                'name' => $source->name,
                'type' => $source->type->value,
                'requires_external_reference' => $source->type->requiresExternalReference(),
                'requires_company' => $source->type->requiresCompany(),
                'is_walk_in' => $source->type->isWalkIn(),
            ])
            ->all());
    }

    /**
     * @return list<array{id: int, name: string, type: string}>
     */
    public function allForProperty(Property $property): array
    {
        return array_values(BookingSource::query()
            ->where('property_id', $property->id)
            ->ordered()
            ->get()
            ->sortBy(static fn (BookingSource $source): array => [$source->type->listOrder(), $source->sort_order, $source->id])
            ->map(static fn (BookingSource $source): array => [
                'id' => $source->id,
                'name' => $source->name,
                'type' => $source->type->value,
            ])
            ->all());
    }
}
