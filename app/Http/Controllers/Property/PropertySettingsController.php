<?php

declare(strict_types=1);

namespace App\Http\Controllers\Property;

use App\Actions\Property\UpdatePropertySettings;
use App\Data\Property\PropertySettingData;
use App\Enums\Property\Locale;
use App\Enums\Property\WeekendNights;
use App\Http\Controllers\Controller;
use App\Http\Requests\Property\UpdatePropertySettingsRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Property\SettingsLock;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class PropertySettingsController extends Controller
{
    public function edit(Property $property, SettingsLock $settingsLock): Response
    {
        $settings = $property->settings()->firstOrFail();

        return Inertia::render('property/settings/general', [
            'settings' => PropertySettingData::fromSetting($settings),
            'coreSettingsLocked' => $settingsLock->locksCoreSettings($property),
            'locales' => array_map(
                static fn (Locale $item): array => ['value' => $item->value, 'label' => $item->label()],
                Locale::cases(),
            ),
            'weekendNights' => array_map(
                static fn (WeekendNights $item): array => ['value' => $item->value, 'label' => $item->label()],
                WeekendNights::cases(),
            ),
        ]);
    }

    public function update(
        UpdatePropertySettingsRequest $request,
        Property $property,
        UpdatePropertySettings $updateSettings,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $updateSettings($actor, $property, $request->validated());

        Toast::success(__('Property settings saved.'));

        return to_route('property.settings.general', ['property' => $property->code]);
    }
}
