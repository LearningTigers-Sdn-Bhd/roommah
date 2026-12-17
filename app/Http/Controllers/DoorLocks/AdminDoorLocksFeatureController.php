<?php

declare(strict_types=1);

namespace App\Http\Controllers\DoorLocks;

use App\Actions\DoorLocks\SetStaffDoorLocksFeature;
use App\Http\Controllers\Controller;
use App\Http\Requests\DoorLocks\SetDoorLocksEnabledRequest;
use App\Models\Property\Property;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

final class AdminDoorLocksFeatureController extends Controller
{
    public function __invoke(SetDoorLocksEnabledRequest $request, Property $property, SetStaffDoorLocksFeature $setFeature): RedirectResponse
    {
        $enabled = $request->enabled();
        $setFeature($property, $enabled);

        Toast::success($enabled ? __('Door locks feature enabled.') : __('Door locks feature disabled.'));

        return to_route('admin.properties.features', $property);
    }
}
