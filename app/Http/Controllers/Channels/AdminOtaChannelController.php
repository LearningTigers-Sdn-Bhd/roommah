<?php

declare(strict_types=1);

namespace App\Http\Controllers\Channels;

use App\Actions\Channels\CreateOtaChannel;
use App\Actions\Channels\ReorderOtaChannels;
use App\Actions\Channels\SetOtaChannelActive;
use App\Actions\Channels\UpdateOtaChannel;
use App\Data\Channels\OtaChannelData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Channels\OtaChannelRequest;
use App\Http\Requests\Channels\ReorderOtaChannelsRequest;
use App\Http\Requests\Channels\SetOtaChannelActiveRequest;
use App\Models\Channels\OtaChannel;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manages the global OTA catalogue on the Admin Channels page (list, create, rename, active toggle, order).
 */
final class AdminOtaChannelController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/channels/index', [
            'channels' => OtaChannel::query()
                ->ordered()
                ->get()
                ->map(OtaChannelData::fromModel(...))
                ->values()
                ->all(),
        ]);
    }

    public function store(OtaChannelRequest $request, CreateOtaChannel $createOtaChannel): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $channel = $createOtaChannel($actor, $request->channelName(), $request->channexCode());

        if ($channel === null) {
            Toast::error(__('A channel with this name already exists.'));

            return to_route('admin.channels.index');
        }

        Toast::success(__(':name added.', ['name' => $channel->name]));

        return to_route('admin.channels.index');
    }

    public function update(OtaChannelRequest $request, OtaChannel $ota, UpdateOtaChannel $updateOtaChannel): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $updateOtaChannel($actor, $ota, $request->channelName(), $request->channexCode())) {
            Toast::error(__('This channel cannot be renamed.'));

            return to_route('admin.channels.index');
        }

        Toast::success(__('Channel updated.'));

        return to_route('admin.channels.index');
    }

    public function active(SetOtaChannelActiveRequest $request, OtaChannel $ota, SetOtaChannelActive $setActive): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $setActive($actor, $ota, $request->boolean('active'))) {
            Toast::error(__('That change did not apply. Reload the page and try again.'));

            return to_route('admin.channels.index');
        }

        Toast::success(__('Channel saved.'));

        return to_route('admin.channels.index');
    }

    public function reorder(ReorderOtaChannelsRequest $request, ReorderOtaChannels $reorderOtaChannels): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $reorderOtaChannels($actor, $request->orderedIds())) {
            Toast::error(__('The channels changed. Reload the page and try again.'));

            return to_route('admin.channels.index');
        }

        return to_route('admin.channels.index');
    }
}
