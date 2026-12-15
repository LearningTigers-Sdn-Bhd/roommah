<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReservationListPageData extends Data
{
    /**
     * @param  list<ReservationListItemData>  $items
     * @param  array{current_page: int, last_page: int, per_page: int, total: int}  $pagination
     * @param  list<ReservationViewData>  $views
     * @param  list<array{id: int, name: string, type: string}>  $bookingSources
     * @param  list<array{value: string, label: string}>  $statuses
     */
    public function __construct(
        public array $items,
        public array $pagination,
        public ReservationListFiltersData $filters,
        public ReservationViewData $openView,
        public array $views,
        public array $bookingSources,
        public array $statuses,
        public string $businessDate,
        public string $currency,
        public bool $canManageReservations,
        public bool $canManageViews,
        public bool $canViewGuests,
    ) {}
}
