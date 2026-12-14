<?php

declare(strict_types=1);

namespace App\Http\Controllers\Transportation;

use App\Actions\Transportation\DeleteVanJob;
use App\Actions\Transportation\SaveVanJob;
use App\Actions\Transportation\SetVanJobDone;
use App\Actions\Transportation\VanJob;
use App\Http\Requests\Transportation\VanJobRequest;
use App\Models\Property\Property;
use App\Models\Transportation\TransportRun;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class VanJobController
{
    public function store(VanJobRequest $request, Property $property, SaveVanJob $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $save($actor, $property, $request->validated());
        Toast::success(__('Van job added.'));

        return back();
    }

    public function update(VanJobRequest $request, Property $property, TransportRun $run, SaveVanJob $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $save($actor, $property, $request->validated(), $run);
        Toast::success(__('Van job saved.'));

        return back();
    }

    public function destroy(Request $request, Property $property, TransportRun $run, DeleteVanJob $delete): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $delete($actor, $property, $run);
        Toast::success(__('Van job deleted.'));

        return back();
    }

    public function done(Request $request, Property $property, TransportRun $run, SetVanJobDone $setDone): RedirectResponse
    {
        VanJob::ensureScoped($property, $run);
        $input = $request->validate(['done' => ['required', 'boolean']]);

        /** @var User $actor */
        $actor = $request->user();
        $setDone($actor, $property, $run, (bool) $input['done']);

        return back();
    }
}
