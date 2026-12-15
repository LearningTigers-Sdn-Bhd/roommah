<?php

declare(strict_types=1);

namespace App\Http\Controllers\Packages;

use App\Features\Packages;
use App\Http\Requests\Packages\PackageFeatureRequest;
use App\Models\Property\Property;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Laravel\Pennant\Feature;

final class AdminPackagesFeatureController
{
    public function __invoke(PackageFeatureRequest $request, Property $property): RedirectResponse
    {
        $validated = $request->validated();
        $active = (bool) $validated['active'];
        $feature = Feature::for($property);
        $active ? $feature->activate(Packages::class) : $feature->deactivate(Packages::class);
        Toast::success($active ? __('Packages are on.') : __('Packages are off.'));

        return to_route('admin.properties.show', ['property' => $property]);
    }
}
