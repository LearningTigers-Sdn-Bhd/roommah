<?php

declare(strict_types=1);

namespace App\Http\Controllers\Transportation;

use App\Actions\Transportation\ResetBoatSailings;
use App\Actions\Transportation\SaveBoatSailing;
use App\Http\Requests\Transportation\BoatSailingRequest;
use App\Models\Property\Property;
use App\Models\Transportation\TransportDeparture;
use Illuminate\Http\RedirectResponse;

final class BoatSailingController
{
    public function store(BoatSailingRequest $request, Property $property, TransportDeparture $transportDeparture, string $date, SaveBoatSailing $save): RedirectResponse
    {
        $save($transportDeparture, $date, $request->validated());

        return back();
    }

    public function update(BoatSailingRequest $request, Property $property, TransportDeparture $transportDeparture, string $date, int $run, SaveBoatSailing $save): RedirectResponse
    {
        $save($transportDeparture, $date, $request->validated(), $run);

        return back();
    }

    public function destroy(BoatSailingRequest $request, Property $property, TransportDeparture $transportDeparture, string $date, ResetBoatSailings $reset, ?int $run = null): RedirectResponse
    {
        $reset($transportDeparture, $date, $run);

        return back();
    }
}
