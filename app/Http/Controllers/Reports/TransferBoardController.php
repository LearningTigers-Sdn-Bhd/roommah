<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transportation\TransferBoardRequest;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Reports\TransferBoard;
use Inertia\Inertia;
use Inertia\Response;

final class TransferBoardController extends Controller
{
    public function index(TransferBoardRequest $request, Property $property, TransferBoard $board, PropertyBusinessDate $businessDate): Response
    {
        $today = $businessDate->date($property)->toDateString();
        $date = $request->boardDate() ?? $today;
        $canViewGuests = $request->user()?->can(PermissionEnum::GuestsView->value) ?? false;
        $canManage = $request->user()?->can(PermissionEnum::ReservationsManage->value) ?? false;

        return Inertia::render('transfers/index', [
            'date' => $date,
            'today' => $today,
            'isPast' => $date < $today,
            'view' => $request->boardView(),
            ...$board->forDate($property, $date, $canViewGuests, $canManage),
            'can' => ['manage' => $canManage, 'viewGuests' => $canViewGuests],
        ]);
    }
}
