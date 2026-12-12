<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Models\Property\Property;
use App\Models\Reservations\ReservationView;
use Illuminate\Http\Request;

/**
 * Counts reservations for each visible saved view using the exact same filter/query rules as the list.
 */
final class ReservationListCounts
{
    public function __construct(
        private ReservationViews $views,
        private ReservationListFilters $filters,
        private ReservationListQuery $listQuery,
    ) {}

    /**
     * @return array<string, int> Keyed by ReservationView::key()
     */
    public function forVisibleViews(
        Property $property,
        Request $request,
        ReservationView $openView,
        int $openViewTotal,
        bool $canViewGuests = true,
    ): array {
        $counts = [];

        foreach ($this->views->visible($property) as $view) {
            $key = $view->key();

            if ($key === $openView->key()) {
                $counts[$key] = $openViewTotal;

                continue;
            }

            $viewFilters = $this->filters->fromRequest($property, $request, $view);
            $counts[$key] = $this->listQuery->build($property, $viewFilters, $canViewGuests)->count('reservations.id');
        }

        return $counts;
    }
}
