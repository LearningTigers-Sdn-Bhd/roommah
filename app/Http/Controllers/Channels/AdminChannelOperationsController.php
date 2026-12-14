<?php

declare(strict_types=1);

namespace App\Http\Controllers\Channels;

use App\Actions\Channels\ImportFutureBookings;
use App\Actions\Channels\ResolveChannelAlert;
use App\Actions\Channels\RetryChannelRevision;
use App\Http\Controllers\Controller;
use App\Models\Channels\ChannelAlert;
use App\Models\Channels\ChannelBookingRevision;
use App\Models\Channels\ChannelConnection;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Channels\ChannelAccess;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Recovery and import actions on the admin property Channels tab: retry refused bookings,
 * resolve open alerts, and request future bookings from supported active OTA connections.
 */
final class AdminChannelOperationsController extends Controller
{
    public function __construct(private ChannelAccess $access) {}

    public function retryRevision(
        Request $request,
        Property $property,
        ChannelBookingRevision $revision,
        RetryChannelRevision $retry,
    ): RedirectResponse {
        $this->access->revision($property, $revision);
        /** @var User $actor */
        $actor = $request->user();
        $result = $retry($actor, $revision);

        $result->ok ? Toast::success($result->message) : Toast::error($result->message);

        return to_route('admin.properties.channels.show', ['property' => $property->code]);
    }

    public function resolveAlert(
        Request $request,
        Property $property,
        ChannelAlert $alert,
        ResolveChannelAlert $resolve,
    ): RedirectResponse {
        $this->access->alert($property, $alert);
        /** @var User $actor */
        $actor = $request->user();
        $result = $resolve($actor, $alert);

        $result->ok ? Toast::success($result->message) : Toast::error($result->message);

        return to_route('admin.properties.channels.show', ['property' => $property->code]);
    }

    public function importBookings(
        Request $request,
        Property $property,
        ChannelConnection $connection,
        ImportFutureBookings $import,
    ): RedirectResponse {
        $this->access->connection($property, $connection);
        /** @var User $actor */
        $actor = $request->user();
        $result = $import($actor, $connection);

        $result->ok ? Toast::success($result->message) : Toast::error($result->message);

        return to_route('admin.properties.channels.show', ['property' => $property->code]);
    }
}
