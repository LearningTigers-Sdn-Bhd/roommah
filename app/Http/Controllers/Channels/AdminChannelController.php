<?php

declare(strict_types=1);

namespace App\Http\Controllers\Channels;

use App\Actions\Channels\QueueChannelFullSync;
use App\Actions\Channels\StartChannelStructureSync;
use App\Data\Channels\ChannelPreviewRowData;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Channels\ChannelAccess;
use App\Services\Channels\ChannelActionResult;
use App\Services\Channels\ChannelCertificationChecklist;
use App\Services\Channels\ChannelOverview;
use App\Services\Channels\ChannelStructurePair;
use App\Services\Channels\ChannelStructurePreview;
use App\Services\Property\PropertyNavigation;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The admin Channels tab: Channex status, sync preview, synced items, alerts, recent bookings, and checklist.
 */
final class AdminChannelController extends Controller
{
    public function show(
        Property $property,
        ChannelOverview $overview,
        ChannelStructurePreview $preview,
        ChannelCertificationChecklist $checklist,
        PropertyNavigation $navigation,
    ): Response {
        $structure = $preview->forProperty($property);

        return Inertia::render('admin/properties/channels', [
            'propertyNav' => $navigation->for($property),
            'status' => $overview->status($property),
            'otas' => $overview->otaRows($property),
            'synced' => $overview->synced($property),
            'failedBookings' => $overview->failedBookings($property),
            'alerts' => $overview->alerts($property),
            'recentBookings' => $overview->recentBookings($property),
            'certification' => $checklist->forProperty($property),
            'preview' => [
                'rows' => array_map(static fn (ChannelStructurePair $pair): ChannelPreviewRowData => ChannelPreviewRowData::fromPair($pair), $structure->pairs),
                'blockedReason' => $structure->blockedReason,
                'roomTypeCount' => $structure->roomTypeCount(),
                'ratePlanCount' => $structure->ratePlanCount(),
                'skippedCount' => $structure->skippedCount(),
            ],
        ]);
    }

    public function sync(Request $request, Property $property, StartChannelStructureSync $start): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $result = $start($actor, $property);

        $result->ok ? Toast::success($result->message) : Toast::error($result->message);

        return to_route('admin.properties.channels.show', ['property' => $property->code]);
    }

    public function fullRefresh(Request $request, Property $property, ChannelAccess $access, QueueChannelFullSync $queueFullSync): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $channelProperty = $access->forProperty($property);

        $result = $channelProperty === null
            ? ChannelActionResult::failed(__('Sync the structure to Channex first.'))
            : $queueFullSync($channelProperty, $actor);

        $result->ok ? Toast::success($result->message) : Toast::error($result->message);

        return to_route('admin.properties.channels.show', ['property' => $property->code]);
    }

    public function certification(Property $property, ChannelCertificationChecklist $checklist): JsonResponse
    {
        return response()->json($checklist->forProperty($property));
    }
}
