<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Models\Folio\FolioLine;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\Reservations\UnitNight;
use Illuminate\Support\Collection;

/**
 * Resolves the owning reservation_unit_id for a collection of folio lines in at most two batch queries.
 */
final class LineSourceUnits
{
    /**
     * @param  Collection<int, FolioLine>  $lines
     * @return array<string, int> Map of "{source_type}:{source_id}" => reservation_unit_id
     */
    public function for(Collection $lines): array
    {
        $result = [];
        $bySource = $lines->whereNotNull('source_id')->groupBy('source_type');
        $unitMorph = (new ReservationUnit)->getMorphClass();

        foreach ($bySource->get($unitMorph, []) as $line) {
            /** @var FolioLine $line */
            if ($line->source_id !== null) {
                $result[$unitMorph.':'.$line->source_id] = (int) $line->source_id;
            }
        }

        foreach ([UnitNight::class, UnitAddOn::class] as $modelClass) {
            $morph = (new $modelClass)->getMorphClass();
            $ids = $bySource->get($morph, collect())
                ->pluck('source_id')
                ->filter()
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if ($ids === []) {
                continue;
            }

            foreach ($modelClass::query()->whereIn('id', $ids)->pluck('reservation_unit_id', 'id') as $id => $unitId) {
                $result[$morph.':'.$id] = (int) $unitId;
            }
        }

        return $result;
    }
}
