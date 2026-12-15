<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Actions\Reservations\UpdateGuestEmailTemplate;
use App\Enums\Reservations\GuestEmailKey;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Reservations\GuestEmailTemplates;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manages property-scoped guest email template settings behind settings.manage.
 */
final class GuestEmailSettingsController extends Controller
{
    public function index(Property $property, GuestEmailTemplates $templates): Response
    {
        return Inertia::render('settings/guest-emails/index', [
            'templates' => $templates->allForProperty($property),
        ]);
    }

    public function update(
        Request $request,
        Property $property,
        string $email,
        UpdateGuestEmailTemplate $updater,
    ): RedirectResponse {
        $key = GuestEmailKey::tryFrom($email);
        abort_if($key === null, 404);

        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
        ]);

        /** @var User $user */
        $user = $request->user();

        try {
            $updater->save($user, $property, $key, (string) $validated['subject'], (string) $validated['body']);
        } catch (ActionRefused $refused) {
            return back()->withErrors(['body' => $refused->getMessage()]);
        }

        Toast::success(__('Guest email saved.'));

        return to_route('settings.guest-emails.index', ['property' => $property]);
    }

    public function reset(
        Request $request,
        Property $property,
        string $email,
        UpdateGuestEmailTemplate $updater,
    ): RedirectResponse {
        $key = GuestEmailKey::tryFrom($email);
        abort_if($key === null, 404);

        /** @var User $user */
        $user = $request->user();
        $updater->reset($user, $property, $key);

        Toast::success(__('Guest email reset to the default.'));

        return to_route('settings.guest-emails.index', ['property' => $property]);
    }
}
