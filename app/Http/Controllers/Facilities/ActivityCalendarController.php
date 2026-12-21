<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facilities;

use App\Actions\Facilities\AssignFacilitySlotCrew;
use App\Enums\Staff\PermissionEnum;
use App\Http\Requests\Facilities\ActivityCalendarRequest;
use App\Http\Requests\Facilities\AssignFacilitySlotCrewRequest;
use App\Http\Requests\Facilities\FacilityDayRequest;
use App\Http\Requests\Facilities\FacilityTimelineRequest;
use App\Models\Facilities\Facility;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Facilities\ActivityCalendar;
use App\Services\Facilities\FacilityTimeline;
use App\Services\Facilities\FacilityTimelineDay;
use App\Services\Facilities\ReservationFacilities;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class ActivityCalendarController
{
    public function index(ActivityCalendarRequest $request, Property $property, ActivityCalendar $calendar, ReservationFacilities $facilities): Response|JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($request->expectsJson() && $request->filled('reference')) {
            abort_unless($actor->can(PermissionEnum::FacilitiesBook->value), 403);

            return response()->json($facilities->calendarOptions($property, $request->validated('reference')));
        }

        return Inertia::render('activities/index', [
            ...$calendar->forWeek($property, $request->validated('date'), $request->validated('view', 'week') ?? 'week'),
            'canAssign' => $actor->can(PermissionEnum::FacilitiesBook->value),
        ]);
    }

    public function assign(AssignFacilitySlotCrewRequest $request, Property $property, Facility $facility, AssignFacilitySlotCrew $assign): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $assign($actor, $facility, $request->validated('date'), $request->validated('starts_at'), $request->validated('ends_at'), $request->crew());

        return back();
    }

    public function timeline(FacilityTimelineRequest $request, Property $property, FacilityTimeline $timeline, PropertyToday $today): JsonResponse
    {
        [$from, $to] = $request->window($today->date($property));

        return response()->json($timeline->forWindow($property, $from, $to));
    }

    public function day(FacilityDayRequest $request, Property $property, Facility $facility, FacilityTimelineDay $day): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return response()->json($day->for($facility, $request->validated('date'), $actor->can(PermissionEnum::GuestsView->value)));
    }
}
