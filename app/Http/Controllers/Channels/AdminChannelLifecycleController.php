<?php

declare(strict_types=1);

namespace App\Http\Controllers\Channels;

use App\Actions\Channels\ActivateChannel;
use App\Actions\Channels\DisconnectChannel;
use App\Actions\Channels\PauseChannel;
use App\Actions\Channels\SetChannelUnmappedRatePlan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Channels\SetChannelUnmappedRatePlanRequest;
use App\Models\Channels\ChannelConnection;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Channels\ChannelAccess;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Start, pause or disconnect one OTA connection, and choose the plan for OTA rates that are not mapped.
 */
final class AdminChannelLifecycleController extends Controller
{
    public function __construct(private ChannelAccess $access) {}

    public function activate(Request $request, Property $property, ChannelConnection $connection, ActivateChannel $activate): RedirectResponse
    {
        $this->access->connection($property, $connection);
        /** @var User $actor */
        $actor = $request->user();
        $result = $activate($actor, $connection);

        $result->ok ? Toast::success($result->message) : Toast::error($result->message);

        return $this->back($property, $connection);
    }

    public function pause(Request $request, Property $property, ChannelConnection $connection, PauseChannel $pause): RedirectResponse
    {
        $this->access->connection($property, $connection);
        /** @var User $actor */
        $actor = $request->user();
        $result = $pause($actor, $connection);

        $result->ok ? Toast::success($result->message) : Toast::error($result->message);

        return $this->back($property, $connection);
    }

    public function disconnect(Request $request, Property $property, ChannelConnection $connection, DisconnectChannel $disconnect): RedirectResponse
    {
        $this->access->connection($property, $connection);
        /** @var User $actor */
        $actor = $request->user();
        $result = $disconnect($actor, $connection);

        $result->ok ? Toast::success($result->message) : Toast::error($result->message);

        return to_route('admin.properties.channels.show', ['property' => $property->code]);
    }

    public function unmappedRatePlan(
        SetChannelUnmappedRatePlanRequest $request,
        Property $property,
        ChannelConnection $connection,
        SetChannelUnmappedRatePlan $setUnmapped,
    ): RedirectResponse {
        $this->access->connection($property, $connection);
        /** @var User $actor */
        $actor = $request->user();
        $result = $setUnmapped($actor, $connection, $request->ratePlanId());

        $result->ok ? Toast::success($result->message) : Toast::error($result->message);

        return $this->back($property, $connection);
    }

    private function back(Property $property, ChannelConnection $connection): RedirectResponse
    {
        return to_route('admin.properties.channels.mapping', [
            'property' => $property->code,
            'connection' => $connection->id,
        ]);
    }
}
