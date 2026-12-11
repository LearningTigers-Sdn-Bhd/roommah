<?php

declare(strict_types=1);

namespace App\Http\Controllers\Notifications;

use App\Actions\Notifications\UpdateUserNotificationPreference;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\UpdateNotificationPreferenceRequest;
use App\Models\User;
use App\Services\Notifications\NotificationPreferences;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class UserNotificationPreferenceController extends Controller
{
    public function edit(Request $request, NotificationPreferences $preferences): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('account/notifications', [
            'rows' => $preferences->userMatrix($user),
        ]);
    }

    public function update(
        UpdateNotificationPreferenceRequest $request,
        UpdateUserNotificationPreference $updatePreference,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $updatePreference(
            $user,
            $request->notificationType(),
            $request->notificationChannel(),
            $request->enabled(),
        );

        return back();
    }
}
