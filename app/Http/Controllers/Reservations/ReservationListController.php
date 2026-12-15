<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Data\Reservations\ReservationListItemData;
use App\Data\Reservations\ReservationListPageData;
use App\Data\Reservations\ReservationViewData;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationView;
use App\Models\User;
use App\Services\Reservations\BookingSourceOptions;
use App\Services\Reservations\ReservationListCounts;
use App\Services\Reservations\ReservationListFilters;
use App\Services\Reservations\ReservationListQuery;
use App\Services\Reservations\ReservationViews;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Serves the property-scoped reservation list with filters, allowlisted sort, pagination, and view counts.
 */
final class ReservationListController extends Controller
{
    public function index(
        Request $request,
        Property $property,
        ReservationViews $views,
        ReservationListFilters $filterParser,
        ReservationListQuery $listQuery,
        ReservationListCounts $countsService,
        BookingSourceOptions $sourceOptions,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        $canViewGuests = $user->can(PermissionEnum::GuestsView->value);
        $tabInput = $request->input('filter.tab');
        $openView = $views->resolveOpen($property, is_string($tabInput) ? $tabInput : null);
        $filters = $filterParser->fromRequest($property, $request, $openView);
        $paginator = $listQuery->paginate($property, $filters, $canViewGuests);
        $counts = $countsService->forVisibleViews($property, $request, $openView, $paginator->total(), $canViewGuests);

        $visibleViews = array_values($views->visible($property)->map(
            static fn (ReservationView $view): ReservationViewData => ReservationViewData::fromModel($view, $counts[$view->key()] ?? 0),
        )->all());

        $items = array_values(array_map(
            static fn (Reservation $reservation): ReservationListItemData => ReservationListItemData::fromModel($reservation, $canViewGuests),
            $paginator->items(),
        ));

        return Inertia::render('reservations/index', new ReservationListPageData(
            items: $items,
            pagination: [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            filters: $filters,
            openView: ReservationViewData::fromModel($openView, $paginator->total()),
            views: $visibleViews,
            bookingSources: $sourceOptions->allForProperty($property),
            statuses: ReservationStatus::options(),
            businessDate: $filterParser->businessDate($property)->toDateString(),
            currency: (string) ($property->settings->currency ?? 'MYR'),
            canManageReservations: $user->can(PermissionEnum::ReservationsManage->value),
            canManageViews: $user->can(PermissionEnum::SettingsManage->value),
            canViewGuests: $canViewGuests,
        ));
    }
}
