<?php

declare(strict_types=1);

namespace App\Http\Controllers\FrontDesk;

use App\Actions\FrontDesk\UpdateTimelineSettings;
use App\Enums\FrontDesk\OccupancyPosition;
use App\Enums\FrontDesk\RoomDayState;
use App\Enums\FrontDesk\StayViewGrouping;
use App\Enums\FrontDesk\TimelineOccupancyRows;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\RoomBlockReason;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\FrontDesk\StayViewRoomsRequest;
use App\Http\Requests\FrontDesk\StayViewTimelineRequest;
use App\Http\Requests\FrontDesk\UpdateTimelineSettingsRequest;
use App\Models\FrontDesk\TimelineSetting;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\FrontDesk\StayView\StayFolioPeek;
use App\Services\FrontDesk\StayView\StayViewOccupancy;
use App\Services\FrontDesk\StayView\StayViewOverlays;
use App\Services\FrontDesk\StayView\StayViewQuery;
use App\Services\FrontDesk\StayView\StayViewVersion;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Thin controller for Timeline View, Room View, lightweight version polling, folio peek, and timeline settings.
 */
final class StayViewController extends Controller
{
    public function __construct(
        private StayViewQuery $query,
        private StayViewOverlays $overlays,
        private StayViewOccupancy $occupancy,
        private CurrentBusinessDate $businessDate,
    ) {}

    public function timeline(StayViewTimelineRequest $request, Property $property): Response
    {
        /** @var User $user */
        $user = $request->user();
        $property->loadMissing('settings');
        $today = CarbonImmutable::now($property->settings->time_zone ?? (string) config('app.timezone'))->startOfDay();
        [$from, $to] = $request->window($today);

        $window = $this->query->window($property, $from, $to);
        $rows = $this->query->rows($property);
        $canViewGuests = $user->can(PermissionEnum::GuestsView->value);
        $canViewFolio = $user->can(PermissionEnum::ReservationsView->value);
        $canBlockRooms = $user->can(PermissionEnum::RoomsBlock->value);

        $stays = $this->query->stays($property, $from, $to, $canViewGuests, $canViewFolio);
        $blocks = $this->overlays->blocks($property, $from, $to, $canBlockRooms);

        return Inertia::render('front-desk/timeline', [
            'window' => $window,
            'rooms' => $rows,
            'stays' => $stays,
            'dayUses' => $this->overlays->dayUses($property, $from, $to, $canViewGuests),
            'blocks' => $blocks,
            'rates' => $this->overlays->rates($property, $from, $to),
            'occupancy' => $this->occupancy->calculate($window['dates'], $rows, $stays, $blocks),
            'timelineSettings' => TimelineSetting::forProperty($property)->toContract(),
            'groupingOptions' => StayViewGrouping::options(),
            'statusOptions' => array_map(static fn (HousekeepingStatus $s): array => ['value' => $s->value, 'label' => $s->label()], HousekeepingStatus::cases()),
            'occupancyPositionOptions' => OccupancyPosition::options(),
            'occupancyRowsOptions' => TimelineOccupancyRows::options(),
            'blockReasons' => array_map(static fn (RoomBlockReason $r): array => ['value' => $r->value, 'label' => $r->label()], RoomBlockReason::cases()),
            'currency' => $property->settings->currency ?? 'MYR',
            'permissions' => [
                'can_view_reservations' => $user->can(PermissionEnum::ReservationsView->value),
                'can_manage_reservations' => $user->can(PermissionEnum::ReservationsManage->value),
                'can_view_guests' => $canViewGuests,
                'can_view_folio' => $canViewFolio,
                'can_block_rooms' => $canBlockRooms,
                'can_edit_rates' => $user->can(PermissionEnum::RatesManage->value),
                'can_waive_fees' => $user->can(PermissionEnum::FrontDeskWaiveFees->value),
                'can_manage_timeline_settings' => $user->can(PermissionEnum::SettingsManage->value),
            ],
        ]);
    }

    public function rooms(StayViewRoomsRequest $request, Property $property): Response
    {
        /** @var User $user */
        $user = $request->user();
        $property->loadMissing('settings');
        $today = CarbonImmutable::now($property->settings->time_zone ?? (string) config('app.timezone'))->startOfDay();
        $date = $request->onDate($this->businessDate->date($property) ?? $today);

        $window = $this->query->window($property, $date, $date);
        $canViewGuests = $user->can(PermissionEnum::GuestsView->value);
        $canViewFolio = $user->can(PermissionEnum::ReservationsView->value);
        $canBlockRooms = $user->can(PermissionEnum::RoomsBlock->value);

        return Inertia::render('front-desk/rooms', [
            'window' => $window,
            'rooms' => $this->query->rows($property),
            'stays' => $this->query->stays($property, $date->subDay(), $date, $canViewGuests, $canViewFolio),
            'blocks' => $this->overlays->blocks($property, $date, $date, $canBlockRooms),
            'groupingOptions' => StayViewGrouping::options(),
            'statusOptions' => array_map(static fn (HousekeepingStatus $s): array => ['value' => $s->value, 'label' => $s->label()], HousekeepingStatus::cases()),
            'showOptions' => RoomDayState::options(),
            'blockReasons' => array_map(static fn (RoomBlockReason $r): array => ['value' => $r->value, 'label' => $r->label()], RoomBlockReason::cases()),
            'currency' => $property->settings->currency ?? 'MYR',
            'permissions' => [
                'can_view_reservations' => $user->can(PermissionEnum::ReservationsView->value),
                'can_manage_reservations' => $user->can(PermissionEnum::ReservationsManage->value),
                'can_view_guests' => $canViewGuests,
                'can_view_folio' => $canViewFolio,
                'can_block_rooms' => $canBlockRooms,
            ],
        ]);
    }

    public function version(StayViewTimelineRequest $request, Property $property, StayViewVersion $version): JsonResponse
    {
        $property->loadMissing('settings');
        $today = CarbonImmutable::now($property->settings->time_zone ?? (string) config('app.timezone'))->startOfDay();
        [$from, $to] = $request->window($today);

        return response()->json($version->forWindow($property, $from, $to));
    }

    public function folio(Property $property, Reservation $reservation, StayFolioPeek $peek): JsonResponse
    {
        return response()->json($peek->for($property, $reservation));
    }

    public function updateSettings(
        UpdateTimelineSettingsRequest $request,
        Property $property,
        UpdateTimelineSettings $action,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $action(
            $user,
            $property,
            OccupancyPosition::from((string) $validated['occupancy_position']),
            TimelineOccupancyRows::from((string) $validated['occupancy_rows']),
            isset($validated['default_rate_plan_id']) ? (int) $validated['default_rate_plan_id'] : null,
        );

        return back();
    }
}
