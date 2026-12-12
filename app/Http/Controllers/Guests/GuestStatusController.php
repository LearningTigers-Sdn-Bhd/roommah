<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guests;

use App\Actions\Guests\BlacklistGuest;
use App\Actions\Guests\SetVip;
use App\Actions\Guests\UnblacklistGuest;
use App\Http\Controllers\Controller;
use App\Http\Requests\Guests\BlacklistGuestRequest;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class GuestStatusController extends Controller
{
    public function markVip(Request $request, Property $property, Guest $guest, SetVip $setVip): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($setVip($user, $guest, true)) {
            Toast::success(__(':name is now a VIP.', ['name' => $guest->full_name]));
        } else {
            Toast::error($guest->anonymized_at !== null
                ? __(':name cannot be edited.', ['name' => $guest->full_name])
                : __(':name is already a VIP.', ['name' => $guest->full_name]));
        }

        return back(fallback: route('guests.show', ['property' => $property, 'guest' => $guest]));
    }

    public function unmarkVip(Request $request, Property $property, Guest $guest, SetVip $setVip): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($setVip($user, $guest, false)) {
            Toast::success(__(':name is no longer a VIP.', ['name' => $guest->full_name]));
        } else {
            Toast::error($guest->anonymized_at !== null
                ? __(':name cannot be edited.', ['name' => $guest->full_name])
                : __(':name is not a VIP.', ['name' => $guest->full_name]));
        }

        return back(fallback: route('guests.show', ['property' => $property, 'guest' => $guest]));
    }

    public function blacklist(BlacklistGuestRequest $request, Property $property, Guest $guest, BlacklistGuest $blacklistGuest): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($blacklistGuest($user, $guest, (string) $request->validated('reason'))) {
            Toast::success(__(':name blacklisted.', ['name' => $guest->full_name]));
        } else {
            Toast::error($guest->anonymized_at !== null
                ? __(':name cannot be edited.', ['name' => $guest->full_name])
                : __(':name is already blacklisted.', ['name' => $guest->full_name]));
        }

        return back(fallback: route('guests.show', ['property' => $property, 'guest' => $guest]));
    }

    public function unblacklist(Request $request, Property $property, Guest $guest, UnblacklistGuest $unblacklistGuest): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($unblacklistGuest($user, $guest)) {
            Toast::success(__(':name removed from the blacklist.', ['name' => $guest->full_name]));
        } else {
            Toast::error($guest->anonymized_at !== null
                ? __(':name cannot be edited.', ['name' => $guest->full_name])
                : __(':name is not blacklisted.', ['name' => $guest->full_name]));
        }

        return back(fallback: route('guests.show', ['property' => $property, 'guest' => $guest]));
    }
}
