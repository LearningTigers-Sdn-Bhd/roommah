<?php

declare(strict_types=1);

namespace App\Http\Controllers\Packages;

use App\Actions\Packages\SavePackageSetup;
use App\Http\Requests\Packages\PackageSetupRequest;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Services\Packages\PackageSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PackageSetupController
{
    public function partner(Request $request, Property $property, int $partner, PackageSetup $setup): JsonResponse
    {
        return response()->json($setup->partnerPlans($request->user(), $property, $partner));
    }

    public function show(Request $request, Property $property, RatePlan $ratePlan, PackageSetup $setup): JsonResponse
    {
        return response()->json($setup->read($ratePlan, $request->user()));
    }

    public function update(PackageSetupRequest $request, Property $property, RatePlan $ratePlan, SavePackageSetup $save): RedirectResponse
    {
        $save($ratePlan, $request->validated(), $request->user());

        return back();
    }
}
