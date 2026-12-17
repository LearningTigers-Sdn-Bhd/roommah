<?php

declare(strict_types=1);

namespace App\Http\Controllers\Property;

use App\Features\BedRoomTypes;
use App\Features\EInvoicing;
use App\Models\Property\Property;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Pennant\Feature;

final class AdminPropertyFeatureController
{
    public function __invoke(Request $request, Property $property): RedirectResponse|Response
    {
        $request->validate(['enabled' => ['required', 'boolean']]);
        $flag = match ($request->route()?->getName()) {
            'admin.properties.dorm-beds.feature' => BedRoomTypes::class,
            'admin.properties.e-invoicing.feature' => EInvoicing::class,
            default => abort(404),
        };
        $scope = Feature::for($property);
        $request->boolean('enabled') ? $scope->activate($flag) : $scope->deactivate($flag);

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        Toast::success(__('Feature updated.'));

        return to_route('admin.properties.features', $property);
    }
}
