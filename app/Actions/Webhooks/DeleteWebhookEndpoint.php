<?php

declare(strict_types=1);

namespace App\Actions\Webhooks;

use App\Models\Webhooks\WebhookEndpoint;
use Illuminate\Support\Facades\DB;

/**
 * Removes an endpoint from use. It is switched off and soft-deleted, so its delivery history stays until pruned.
 */
final class DeleteWebhookEndpoint
{
    public function __invoke(WebhookEndpoint $endpoint): void
    {
        DB::transaction(function () use ($endpoint): void {
            $endpoint->update(['is_active' => false]);
            $endpoint->delete();
        });
    }
}
