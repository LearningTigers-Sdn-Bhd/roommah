<?php

declare(strict_types=1);

namespace App\Http\Controllers\Notifications;

use App\Actions\Notifications\UpdatePropertyNotificationSetting;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\UpdateNotificationPreferenceRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Notifications\NotificationPreferences;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class PropertyNotificationSettingsController extends Controller
{
    public function index(Property $property, NotificationPreferences $preferences): Response
    {
        return Inertia::render('property/settings/notifications', [
            'rows' => $preferences->propertyMatrix($property),
        ]);
    }

    public function update(
        UpdateNotificationPreferenceRequest $request,
        Property $property,
        UpdatePropertyNotificationSetting $updateSetting,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $updateSetting(
            $actor,
            $property,
            $request->notificationType(),
            $request->notificationChannel(),
            $request->enabled(),
        );

        return back();
    }
}
