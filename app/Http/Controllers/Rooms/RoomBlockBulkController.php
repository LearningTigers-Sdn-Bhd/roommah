<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rooms;

use App\Actions\Rooms\CancelRoomBlocks;
use App\Actions\Rooms\EndRoomBlocks;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rooms\BulkEndRoomBlocksRequest;
use App\Http\Requests\Rooms\BulkRoomBlocksRequest;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final class RoomBlockBulkController extends Controller
{
    /**
     * The ticked blocks that are running today end. One room status is set for every whole-room
     * block; the blocks that cannot end are listed.
     */
    public function end(BulkEndRoomBlocksRequest $request, Property $property, EndRoomBlocks $endRoomBlocks): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $result = $endRoomBlocks($property, $actor, $request->blocks(), $request->status());

        Inertia::flash('toast', $result->toast('ended', countBlocks: true));

        return back(fallback: route('rooms.room-blocks.index', ['property' => $property->code]));
    }

    /**
     * The ticked blocks that have not started are cancelled. The blocks that have started or
     * ended are listed.
     */
    public function cancel(BulkRoomBlocksRequest $request, Property $property, CancelRoomBlocks $cancelRoomBlocks): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $result = $cancelRoomBlocks($property, $actor, $request->blocks());

        Inertia::flash('toast', $result->toast('cancelled', countBlocks: true));

        return back(fallback: route('rooms.room-blocks.index', ['property' => $property->code]));
    }
}
