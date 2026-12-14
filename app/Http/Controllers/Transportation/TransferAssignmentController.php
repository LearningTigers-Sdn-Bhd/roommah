<?php

declare(strict_types=1);

namespace App\Http\Controllers\Transportation;

use App\Actions\Transportation\AssignTransferRun;
use App\Http\Requests\Transportation\TransferAssignmentRequest;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

final class TransferAssignmentController
{
    public function __invoke(TransferAssignmentRequest $request, Property $property, AssignTransferRun $assign): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();
        $assign($actor, $property, array_values(array_map(intval(...), $data['leg_ids'])),
            isset($data['vehicle_id']) ? (int) $data['vehicle_id'] : null,
            isset($data['driver_id']) ? (int) $data['driver_id'] : null,
            isset($data['guide_id']) ? (int) $data['guide_id'] : null,
            $data['pickup_time'] ?? null);

        return back();
    }
}
