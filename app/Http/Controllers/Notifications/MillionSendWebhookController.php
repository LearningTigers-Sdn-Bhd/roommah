<?php

declare(strict_types=1);

namespace App\Http\Controllers\Notifications;

use App\Actions\Notifications\ApplyMailDeliveryEvent;
use App\Http\Controllers\Controller;
use App\Jobs\Notifications\RetryMailDeliveryEventJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MillionSendWebhookController extends Controller
{
    /**
     * To verify: exact MillionSend payload field names (`type`, `data.email_id`, `data.bounce.message`)
     * until a live delivery webhook is observed. Never answers 500 on an unexpected body.
     */
    public function __invoke(Request $request, ApplyMailDeliveryEvent $applyDeliveryEvent): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);

        if (! is_array($payload)) {
            return response()->json(['ok' => true]);
        }

        $type = $payload['type'] ?? null;
        $data = $payload['data'] ?? null;
        $emailId = is_array($data) ? ($data['email_id'] ?? null) : null;
        $bounce = is_array($data) ? ($data['bounce'] ?? null) : null;
        $reason = is_array($bounce) && is_string($bounce['message'] ?? null)
            ? $bounce['message']
            : null;

        if (is_string($type) && $type !== '' && is_string($emailId) && $emailId !== '') {
            $outcome = $applyDeliveryEvent($type, $emailId, $reason);

            if ($outcome === 'missing') {
                RetryMailDeliveryEventJob::dispatch($type, $emailId, $reason)
                    ->delay(now()->addSeconds(RetryMailDeliveryEventJob::DELAYS[0]));
            }
        }

        return response()->json(['ok' => true]);
    }
}
