<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Actions\Channels\RecordChannelAlert;
use App\Enums\Channels\ChannelAlertEvent;
use App\Features\ChannelManager;
use App\Http\Controllers\Controller;
use App\Jobs\Channels\PullChannelRevisionsJob;
use App\Services\Channels\ChannelAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;

/**
 * Receives signed Channex webhook notifications. Booking events enqueue a feed pull;
 * alert events are stored for admin resolution; unknown or disabled properties return 200 to prevent retries.
 */
final class ChannexWebhookController extends Controller
{
    public function __invoke(Request $request, ChannelAccess $access, RecordChannelAlert $recordChannelAlert): JsonResponse
    {
        $event = $request->json('event');
        $payload = $request->json('payload');
        $externalPropertyId = $request->json('property_id');

        if (! is_string($event) || ! is_string($externalPropertyId) || $externalPropertyId === '') {
            return response()->json(['ok' => true]);
        }

        $channelProperty = $access->forWebhook($externalPropertyId);

        if ($channelProperty === null || ! Feature::for($channelProperty->property)->active(ChannelManager::class)) {
            return response()->json(['ok' => true]);
        }

        if ($event === 'booking') {
            PullChannelRevisionsJob::dispatch($channelProperty->id);
        } elseif (($alert = ChannelAlertEvent::tryFrom($event)) !== null) {
            $recordChannelAlert($channelProperty, $alert, is_array($payload) ? $payload : []);
        }

        return response()->json(['ok' => true]);
    }
}
