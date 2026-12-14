<?php

declare(strict_types=1);

namespace App\Http\Controllers\Meals;

use App\Data\Meals\MealCountsData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Meals\MealCountsRequest;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Meals\MealCounts;
use Inertia\Inertia;
use Inertia\Response;

final class MealCountController extends Controller
{
    public function __invoke(MealCountsRequest $request, Property $property, MealCounts $counts, PropertyBusinessDate $businessDate): Response
    {
        $from = $request->fromDate($businessDate->date($property));
        $to = $request->toDate($from);

        return Inertia::render('meals/counts', new MealCountsData(
            $from->toDateString(),
            $to->toDateString(),
            $counts->between($property, $from, $to),
        ));
    }
}
