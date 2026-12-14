<?php

declare(strict_types=1);

namespace App\Http\Controllers\Channels;

use App\Actions\Channels\StartChannelStructureSync;
use App\Data\Channels\ChannelPreviewRowData;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Channels\ChannelOverview;
use App\Services\Channels\ChannelStructurePair;
use App\Services\Channels\ChannelStructurePreview;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The admin Channels tab: the Channex card with its sync preview, and the OTA rows.
 */
final class AdminChannelController extends Controller
{
    public function show(Property $property, ChannelOverview $overview, ChannelStructurePreview $preview): Response
    {
        $structure = $preview->forProperty($property);

        return Inertia::render('admin/properties/channels', [
            'status' => $overview->status($property),
            'otas' => $overview->otaRows($property),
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
}
