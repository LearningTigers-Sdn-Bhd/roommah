<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Actions\Property\UpdatePropertyProfile;
use App\Actions\Property\UpdatePropertySettings;
use App\Actions\Staff\BulkInviteStaff;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Property\PropertyProfileController;
use App\Http\Controllers\Property\PropertySettingsController;
use App\Http\Controllers\Registration\RegistrationCardSettingsController;
use App\Http\Controllers\Staff\StaffInvitationController;
use App\Http\Requests\Property\UpdatePropertyProfileRequest;
use App\Http\Requests\Property\UpdatePropertySettingsRequest;
use App\Http\Requests\Registration\UpdateRegistrationCardSettingsRequest;
use App\Http\Requests\Staff\BulkInviteStaffRequest;
use App\Models\Property\Property;
use Illuminate\Http\RedirectResponse;

final class PropertySetupController extends Controller
{
    public function profile(
        UpdatePropertyProfileRequest $request,
        Property $property,
        UpdatePropertyProfile $action,
        PropertyProfileController $settings,
    ): RedirectResponse {
        return $settings->update($request, $property, $action);
    }

    public function settings(
        UpdatePropertySettingsRequest $request,
        Property $property,
        UpdatePropertySettings $action,
        PropertySettingsController $settings,
    ): RedirectResponse {
        return $settings->update($request, $property, $action);
    }

    public function registration(
        UpdateRegistrationCardSettingsRequest $request,
        Property $property,
        UpdatePropertySettings $action,
        RegistrationCardSettingsController $settings,
    ): RedirectResponse {
        return $settings->update($request, $property, $action);
    }

    public function inviteTeam(
        BulkInviteStaffRequest $request,
        Property $property,
        BulkInviteStaff $action,
        StaffInvitationController $settings,
    ): RedirectResponse {
        return $settings->bulkStore($request, $property, $action);
    }
}
