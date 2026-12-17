<?php

declare(strict_types=1);

namespace App\Actions\Webhooks;

use App\Models\Property\Property;
use App\Models\User;
use App\Models\Webhooks\WebhookEndpoint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Replaces the secret. Retries from now on sign with the new one only.
 */
final class RotateWebhookSecret
{
    public function __invoke(User $actor, ?Property $property, int $endpointId): string
    {
        return DB::transaction(function () use ($property, $endpointId): string {
            $endpoint = WebhookEndpoint::query()->where('property_id', $property?->id)->whereKey($endpointId)->lockForUpdate()->firstOrFail();
            $secret = 'whsec_'.Str::random(40);
            $endpoint->update(['secret' => $secret]);

            return $secret;
        });
    }
}
