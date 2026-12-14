<?php

declare(strict_types=1);

namespace App\Http\Controllers\Transportation;

use App\Actions\Transportation\UpdateBoatTrip;
use App\Http\Requests\Transportation\BoatTripRequest;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

final class BoatTripController
{
    public function __invoke(BoatTripRequest $request, Property $property, int $leg, UpdateBoatTrip $update): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $update($actor, $property, $leg, $request->validated());

        return back();
    }
}
