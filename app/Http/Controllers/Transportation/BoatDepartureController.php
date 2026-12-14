<?php

declare(strict_types=1);

namespace App\Http\Controllers\Transportation;

use App\Actions\Transportation\SaveBoatDeparture;
use App\Enums\Transportation\TransportMode;
use App\Http\Requests\Transportation\BoatDepartureRequest;
use App\Models\Property\Property;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\TransportRoute;
use App\Services\Transportation\BoatSchedule;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class BoatDepartureController
{
    public function index(Property $property, TransportRoute $transportRoute, BoatSchedule $schedule): Response
    {
        abort_unless($transportRoute->mode === TransportMode::Boat, 404);

        return Inertia::render('settings/transportation/boat-schedule', $schedule->forRoute($transportRoute));
    }

    public function store(BoatDepartureRequest $request, Property $property, TransportRoute $transportRoute, SaveBoatDeparture $save): RedirectResponse
    {
        $save($transportRoute, $request->validated());

        return back();
    }

    public function update(BoatDepartureRequest $request, Property $property, TransportRoute $transportRoute, TransportDeparture $transportDeparture, SaveBoatDeparture $save): RedirectResponse
    {
        $save($transportRoute, $request->validated(), $transportDeparture);

        return back();
    }
}
