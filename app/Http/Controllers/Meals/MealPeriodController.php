<?php

declare(strict_types=1);

namespace App\Http\Controllers\Meals;

use App\Actions\Meals\SaveMealPeriods;
use App\Enums\Meals\MealType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Meals\SaveMealPeriodsRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Meals\MealPeriodDirectory;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class MealPeriodController extends Controller
{
    public function index(Property $property, MealPeriodDirectory $directory): Response
    {
        return Inertia::render('settings/meal-periods', [
            'mealPeriods' => $directory->forProperty($property),
            'mealTypes' => MealType::options(),
            'maxPeriods' => SaveMealPeriodsRequest::MAX_PERIODS,
        ]);
    }

    public function update(SaveMealPeriodsRequest $request, Property $property, SaveMealPeriods $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $save($property, $actor, $request->periods())
            ? Toast::success(__('Meal periods saved.'))
            : Toast::info(__('Nothing changed.'));

        return to_route('settings.meal-periods.index', ['property' => $property->code]);
    }
}
