<?php

declare(strict_types=1);

namespace App\Services\Catalogues;

use App\Models\Catalogues\Tax;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Collection;

/**
 * Identifies taxes flagged for desk collection at check-in on room-night rows.
 */
final class CheckInTaxRule
{
    /**
     * @return Collection<int, Tax>
     */
    public function flaggedTaxes(Property $property): Collection
    {
        return Tax::query()
            ->where('property_id', $property->id)
            ->where('enabled', true)
            ->where('collect_at_check_in', true)
            ->orderBy('id')
            ->get();
    }

    /**
     * Returns the tax ID when the scheduled row key is a room-night tax of a flagged tax.
     *
     * @param  list<int>  $flaggedTaxIds
     */
    public function deskTaxId(string $rowKey, array $flaggedTaxIds): ?int
    {
        if (preg_match('/^night:\d+:tax:(\d+)$/', $rowKey, $matches) !== 1 || ! in_array((int) $matches[1], $flaggedTaxIds, true)) {
            return null;
        }

        return (int) $matches[1];
    }
}
