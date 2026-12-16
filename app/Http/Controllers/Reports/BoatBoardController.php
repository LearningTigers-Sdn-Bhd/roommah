<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transportation\BoatBoardRequest;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Reports\BoatBoard;
use App\Services\Transportation\BoatSchedule;
use Inertia\Inertia;
use Inertia\Response;

final class BoatBoardController extends Controller
{
    public function index(BoatBoardRequest $request, Property $property, BoatBoard $board, PropertyBusinessDate $businessDate, BoatSchedule $schedule): Response
    {
        $today = $businessDate->date($property)->toDateString();
        $date = $request->boardDate() ?? $today;
        $direction = $request->direction();
        $canViewGuests = $request->user()?->can(PermissionEnum::GuestsView->value) ?? false;

        return Inertia::render('boats/index', [
            'date' => $date,
            'today' => $today,
            'isPast' => $date < $today,
            'direction' => $direction,
            ...$board->forDate($property, $date, $direction, $canViewGuests),
            ...($request->user()?->can(PermissionEnum::ReservationsManage->value) ? $schedule->assignments($property) : []),
            'can' => [
                'manage' => $request->user()?->can(PermissionEnum::ReservationsManage->value) ?? false,
                'viewGuests' => $canViewGuests,
            ],
        ]);
    }
}
