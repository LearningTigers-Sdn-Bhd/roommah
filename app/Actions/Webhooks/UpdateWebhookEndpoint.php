<?php

declare(strict_types=1);

namespace App\Actions\Webhooks;

use App\Enums\Webhooks\WebhookEvent;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\User;
use App\Models\Webhooks\WebhookEndpoint;
use App\Services\Webhooks\WebhookUrlGuard;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Changes the name, URL, events or on/off switch. Turning an endpoint back on clears the automatic disable.
 */
final class UpdateWebhookEndpoint
{
    public function __construct(private readonly WebhookUrlGuard $guard) {}

    /** @param  array{name: string, url: string, events: list<string>, is_active: bool}  $input */
    public function __invoke(User $actor, ?Property $property, int $endpointId, array $input): WebhookEndpoint
    {
        return DB::transaction(function () use ($property, $endpointId, $input): WebhookEndpoint {
            $endpoint = WebhookEndpoint::query()->where('property_id', $property?->id)->whereKey($endpointId)->lockForUpdate()->firstOrFail();

            if ($input['url'] !== $endpoint->url) {
                try {
                    $this->guard->pinnedAddress($input['url']);
                } catch (RuntimeException $exception) {
                    throw ActionRefused::because($exception->getMessage(), 'webhook_url_refused');
                }
            }

            $reactivated = $input['is_active'] && ! $endpoint->is_active;
            $endpoint->update([
                'name' => $input['name'],
                'url' => $input['url'],
                'is_active' => $input['is_active'],
                'disabled_at' => $reactivated ? null : $endpoint->disabled_at,
                'disabled_reason' => $reactivated ? null : $endpoint->disabled_reason,
                'failing_since' => $reactivated ? null : $endpoint->failing_since,
            ]);

            DB::table('webhook_endpoint_events')->where('webhook_endpoint_id', $endpoint->id)->delete();
            foreach (array_unique($input['events']) as $event) {
                DB::table('webhook_endpoint_events')->insert([
                    'webhook_endpoint_id' => $endpoint->id, 'property_id' => $property?->id, 'event' => WebhookEvent::from($event)->value,
                ]);
            }

            return $endpoint->refresh();
        });
    }
}
