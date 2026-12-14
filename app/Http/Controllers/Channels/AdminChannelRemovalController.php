<?php

declare(strict_types=1);

namespace App\Http\Controllers\Channels;

use App\Actions\Channels\RemoveChannelRatePlan;
use App\Actions\Channels\RemoveChannelRoomType;
use App\Actions\Channels\RemoveChannelRoomTypeRatePlans;
use App\Http\Controllers\Controller;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelRatePlanMapping;
use App\Models\Channels\ChannelRoomTypeMapping;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Channels\ChannelAccess;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Removes what the property sent to Channex, one item at a time, after the staff member confirmed it. A refusal keeps
 * the mapping and says why.
 */
final class AdminChannelRemovalController extends Controller
{
    public function __construct(private ChannelAccess $access) {}

    public function ratePlan(
        Request $request,
        Property $property,
        ChannelConnection $connection,
        ChannelRatePlanMapping $ratePlanMapping,
        RemoveChannelRatePlan $remove,
    ): RedirectResponse {
        $this->access->connection($property, $connection);
        $this->access->ratePlanMapping($connection, $ratePlanMapping);
        /** @var User $actor */
        $actor = $request->user();
        $result = $remove($actor, $ratePlanMapping);

        $result->ok ? Toast::success($result->message) : Toast::error($result->message);

        return to_route('admin.properties.channels.show', ['property' => $property->code]);
    }

    public function roomType(
        Request $request,
        Property $property,
        ChannelConnection $connection,
        ChannelRoomTypeMapping $roomTypeMapping,
        RemoveChannelRoomType $remove,
    ): RedirectResponse {
        $this->access->connection($property, $connection);
        $this->access->roomTypeMapping($connection, $roomTypeMapping);
        /** @var User $actor */
        $actor = $request->user();
        $result = $remove($actor, $roomTypeMapping);

        $result->ok ? Toast::success($result->message) : Toast::error($result->message);

        return to_route('admin.properties.channels.show', ['property' => $property->code]);
    }

    public function roomTypeRatePlans(
        Request $request,
        Property $property,
        ChannelConnection $connection,
        ChannelRoomTypeMapping $roomTypeMapping,
        RemoveChannelRoomTypeRatePlans $remove,
    ): RedirectResponse {
        $this->access->connection($property, $connection);
        $this->access->roomTypeMapping($connection, $roomTypeMapping);
        /** @var User $actor */
        $actor = $request->user();
        $result = $remove($actor, $roomTypeMapping);
        $result->ok ? Toast::success($result->message) : Toast::error($result->message);

        return to_route('admin.properties.channels.show', ['property' => $property->code]);
    }
}
