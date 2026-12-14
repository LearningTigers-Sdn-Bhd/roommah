<?php

declare(strict_types=1);

namespace App\Http\Controllers\Transportation;

use App\Actions\Transportation\SaveIndependentBoatRun;
use App\Http\Requests\Transportation\IndependentBoatRunRequest;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

final class IndependentBoatRunController
{
    public function store(IndependentBoatRunRequest $request, Property $property, SaveIndependentBoatRun $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $save($actor, $property, $request->validated());

        return back();
    }

    public function update(IndependentBoatRunRequest $request, Property $property, int $run, SaveIndependentBoatRun $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $save($actor, $property, $request->validated(), $run);

        return back();
    }
}
