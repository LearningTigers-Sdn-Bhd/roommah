<?php

declare(strict_types=1);

namespace App\Http\Controllers\BusinessDates;

use App\Data\BusinessDates\BusinessDateData;
use App\Http\Controllers\Controller;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Property\Property;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use Illuminate\Http\JsonResponse;

final class BusinessDateController extends Controller
{
    public function show(
        Property $property,
        CurrentBusinessDate $currentBusinessDate,
        PropertyToday $propertyToday,
    ): JsonResponse {
        $current = $currentBusinessDate->get($property);

        if (! $current instanceof BusinessDate) {
            return response()->json(null);
        }

        return response()->json(
            BusinessDateData::fromBusinessDate($current, $propertyToday->date($property)),
        );
    }
}
