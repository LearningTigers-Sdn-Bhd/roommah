<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guests;

use App\Actions\Guests\MergeGuests;
use App\Http\Controllers\Controller;
use App\Http\Requests\Guests\MergeGuestsRequest;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

final class GuestMergeController extends Controller
{
    public function store(MergeGuestsRequest $request, Property $property, Guest $guest, MergeGuests $mergeGuests): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $duplicate = $property->guests()->findOrFail($request->integer('duplicate_id'));
        $duplicateName = $duplicate->full_name;

        if ($mergeGuests($user, $guest, $duplicate)) {
            Toast::success(__(':duplicate merged into :name.', [
                'duplicate' => $duplicateName,
                'name' => $guest->full_name,
            ]));
        } else {
            Toast::error(__(':duplicate cannot be merged into :name.', [
                'duplicate' => $duplicateName,
                'name' => $guest->full_name,
            ]));
        }

        return to_route('guests.show', ['property' => $property, 'guest' => $guest]);
    }
}
