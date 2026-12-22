<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guests;

use App\Actions\Guests\BulkUpdateGuests;
use App\Http\Controllers\Controller;
use App\Http\Requests\Guests\BulkUpdateGuestsRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Guests\GuestDirectory;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final class GuestBulkController extends Controller
{
    public function __invoke(BulkUpdateGuestsRequest $request, Property $property, GuestDirectory $directory, BulkUpdateGuests $bulkUpdate): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $action = $request->action();
        $result = $bulkUpdate($user, $directory->selected($property, $request->guestIds()), $action, $request->validated('reason'));
        $message = $action->summary(count($result['changed']), count($result['unchanged']), count($result['skipped']));

        $result['changed'] === [] && $result['skipped'] !== [] ? Toast::error($message) : Toast::success($message);

        Inertia::flash('guestBulkSkipped', $result['skipped']);

        return back();
    }
}
