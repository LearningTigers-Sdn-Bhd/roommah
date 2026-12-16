<?php

declare(strict_types=1);

namespace App\Http\Controllers\Packages;

use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Services\Packages\PackageOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PackageOptionsController
{
    public function index(Property $property, PackageOptions $options): JsonResponse
    {
        return response()->json($options->plans($property, false));
    }

    public function tours(Property $property, PackageOptions $options): JsonResponse
    {
        return response()->json($options->plans($property, true));
    }

    public function show(Request $request, Property $property, RatePlan $ratePlan, PackageOptions $options): JsonResponse
    {
        return response()->json($options->detail($request->user(), $property, $ratePlan));
    }
}
