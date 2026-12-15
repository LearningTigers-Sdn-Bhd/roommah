<?php

declare(strict_types=1);

namespace App\Http\Controllers\Registration;

use App\Actions\Property\UpdatePropertySettings;
use App\Actions\Registration\SaveRegistrationCardFields;
use App\Data\Registration\RegistrationCardFieldData;
use App\Data\Registration\RegistrationCardSettingsData;
use App\Enums\Registration\RegistrationCardHeader;
use App\Enums\Registration\RegistrationCardScope;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registration\SaveRegistrationCardFieldsRequest;
use App\Http\Requests\Registration\UpdateRegistrationCardSettingsRequest;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCardFieldSetting;
use App\Models\User;
use App\Services\Property\SettingsLock;
use App\Services\Registration\RegistrationCardFieldRules;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class RegistrationCardSettingsController extends Controller
{
    public function general(Request $request, Property $property, SettingsLock $settingsLock): Response|RedirectResponse
    {
        $property->loadMissing('settings');

        if ($property->settings === null) {
            return to_route('property.settings.general', $property);
        }

        return $this->renderTab($request, $property, $settingsLock, 'general', [
            'registrationCardScopes' => RegistrationCardScope::options(),
        ]);
    }

    public function layout(
        Request $request,
        Property $property,
        SettingsLock $settingsLock,
        RegistrationCardFieldRules $rules,
    ): Response|RedirectResponse {
        $property->loadMissing('settings');

        if ($property->settings === null) {
            return to_route('property.settings.general', $property);
        }

        $nationalityNeeded = $rules->nationalityIsNeededForTax($property);
        $fields = RegistrationCardFieldSetting::query()
            ->where('property_id', $property->id)
            ->ordered()
            ->get()
            ->map(static fn (RegistrationCardFieldSetting $setting): RegistrationCardFieldData => RegistrationCardFieldData::fromModel(
                $setting,
                $property,
                $rules,
                $nationalityNeeded,
            ))
            ->values()
            ->all();

        return $this->renderTab($request, $property, $settingsLock, 'layout', [
            'header' => $property->settings->registration_card_header,
            'headers' => RegistrationCardHeader::options(),
            'fields' => $fields,
        ]);
    }

    public function update(
        UpdateRegistrationCardSettingsRequest $request,
        Property $property,
        UpdatePropertySettings $updatePropertySettings,
    ): RedirectResponse {
        $property->loadMissing('settings');
        abort_if($property->settings === null, 404);

        /** @var User $actor */
        $actor = $request->user();
        $updatePropertySettings($actor, $property, $request->validated());

        Toast::success(__('Registration card settings saved.'));

        return to_route('property.settings.registration-card.general', $property);
    }

    public function updateFields(
        SaveRegistrationCardFieldsRequest $request,
        Property $property,
        SaveRegistrationCardFields $saveRegistrationCardFields,
    ): RedirectResponse {
        $property->loadMissing('settings');
        abort_if($property->settings === null, 404);

        /** @var User $actor */
        $actor = $request->user();
        $saved = $saveRegistrationCardFields(
            $property,
            $actor,
            $request->visibilities(),
            $request->order(),
            $request->cardHeader(),
        );

        if ($saved) {
            Toast::success(__('Registration card layout saved.'));
        } else {
            Toast::error(__('The card fields could not be saved. Reload the page and try again.'));
        }

        return to_route('property.settings.registration-card.layout', $property);
    }

    /**
     * @param  'general'|'layout'  $tab
     * @param  array<string, mixed>  $tabProps
     */
    private function renderTab(
        Request $request,
        Property $property,
        SettingsLock $settingsLock,
        string $tab,
        array $tabProps = [],
    ): Response {
        $settings = $property->settings;
        abort_if($settings === null, 404);

        return Inertia::render('settings/registration-card/edit', [
            'settings' => RegistrationCardSettingsData::fromSetting($settings, $settingsLock->locksCoreSettings($property)),
            'propertyName' => $property->name,
            'tab' => $tab,
            'canManageTerms' => $request->user()?->can(PermissionEnum::RegistrationCardManageTerms->value) ?? false,
            ...$tabProps,
        ]);
    }
}
