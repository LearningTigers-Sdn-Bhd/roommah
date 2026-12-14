<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Actions\Onboarding\DismissRecommendation;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Onboarding\RecommendedSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class RecommendedSetupController
{
    public function index(Property $property, RecommendedSetup $recommendations): JsonResponse
    {
        return response()->json(['items' => $recommendations($property)]);
    }

    public function dismiss(Request $request, Property $property, string $item, DismissRecommendation $dismiss): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $dismiss($property, $actor, $item);

        return to_route('property.dashboard', $property);
    }
}
