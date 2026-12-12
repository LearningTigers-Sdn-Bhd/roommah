<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guests;

use App\Actions\Guests\AnonymizeGuest;
use App\Http\Controllers\Controller;
use App\Http\Requests\Guests\AnonymizeGuestRequest;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

final class GuestAnonymizeController extends Controller
{
    public function store(
        AnonymizeGuestRequest $request,
        Property $property,
        Guest $guest,
        AnonymizeGuest $anonymizeGuest,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $name = $guest->full_name;

        if ($anonymizeGuest($user, $guest)) {
            Toast::success(__(':name archived.', ['name' => $name]));
        } else {
            Toast::error(__(':name cannot be archived.', ['name' => $name]));
        }

        return back(fallback: route('guests.show', ['property' => $property, 'guest' => $guest]));
    }
}
