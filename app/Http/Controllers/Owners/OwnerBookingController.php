<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owners;

use App\Http\Requests\Owners\OwnerBookingsRequest;
use App\Services\Owners\OwnerStatementDirectory;
use App\Services\Owners\OwnerStays;
use Inertia\Inertia;
use Inertia\Response;

final class OwnerBookingController extends OwnerPortalController
{
    public function index(OwnerBookingsRequest $request, OwnerStatementDirectory $directory, OwnerStays $stays): Response
    {
        $scope = $this->scope($request);
        $today = $this->today($request, $directory);
        $from = $request->from($today);
        $to = $request->to($today);
        $room = $request->room();

        // A room of another owner or property is never confirmed to exist.
        abort_if($room !== null && ! $scope->ownsRoom($room), 404);

        return Inertia::render('owner/bookings', [
            'stays' => $stays->forRange($scope, $from, $to, $room, $request->page(), $this->showAmounts($request)),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'room' => $room,
            'showAmounts' => $this->showAmounts($request),
        ]);
    }
}
