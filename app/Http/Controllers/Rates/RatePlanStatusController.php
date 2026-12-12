<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rates;

use App\Actions\Rates\ArchiveRatePlan;
use App\Actions\Rates\ReorderRatePlans;
use App\Actions\Rates\RestoreRatePlan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rates\ReorderRatePlansRequest;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class RatePlanStatusController extends Controller
{
    public function reorder(
        ReorderRatePlansRequest $request,
        Property $property,
        ReorderRatePlans $reorderRatePlans,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $reorderRatePlans($property, $actor, $request->orderedIds());
        Toast::success(__('Rate plan order saved.'));

        return to_route('settings.rate-plans.index', ['property' => $property->code]);
    }

    public function archive(
        Request $request,
        Property $property,
        RatePlan $ratePlan,
        ArchiveRatePlan $archiveRatePlan,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $archiveRatePlan($actor, $ratePlan);
        Toast::success(__(':name archived.', ['name' => $ratePlan->name]));

        return back(fallback: route('settings.rate-plans.index', ['property' => $property->code]));
    }

    public function restore(
        Request $request,
        Property $property,
        RatePlan $ratePlan,
        RestoreRatePlan $restoreRatePlan,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $restoreRatePlan($actor, $ratePlan);
        Toast::success(__(':name restored.', ['name' => $ratePlan->name]));

        return back(fallback: route('settings.rate-plans.index', ['property' => $property->code]));
    }
}
