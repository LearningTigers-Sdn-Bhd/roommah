<?php

declare(strict_types=1);

namespace App\Http\Controllers\BusinessDates;

use App\Actions\BusinessDates\MakePropertyLive;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class AdminPropertyGoLiveController extends Controller
{
    public function __invoke(
        Request $request,
        Property $property,
        MakePropertyLive $makePropertyLive,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $makePropertyLive($actor, $property);

        Toast::success(__('Property :code is now live.', ['code' => $property->code]));

        return to_route('admin.properties.show', ['property' => $property->code]);
    }
}
