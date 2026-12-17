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
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Makes an endpoint. The secret is returned once, here, and never again.
 */
final class CreateWebhookEndpoint
{
    public function __construct(private readonly WebhookUrlGuard $guard) {}

    /**
     * @param  list<string>  $events
     * @return array{0: WebhookEndpoint, 1: string} The endpoint and its plain secret, shown once.
     */
    public function __invoke(User $actor, ?Property $property, string $name, string $url, array $events, bool $active = true): array
    {
        try {
            $this->guard->pinnedAddress($url);
        } catch (RuntimeException $exception) {
            throw ActionRefused::because($exception->getMessage(), 'webhook_url_refused');
        }

        $secret = 'whsec_'.Str::random(40);

        $endpoint = DB::transaction(function () use ($property, $name, $url, $events, $secret, $active): WebhookEndpoint {
            $endpoint = WebhookEndpoint::query()->create([
                'property_id' => $property?->id, 'name' => $name, 'url' => $url, 'secret' => $secret, 'is_active' => $active,
            ]);
            foreach (array_unique($events) as $event) {
                DB::table('webhook_endpoint_events')->insert([
                    'webhook_endpoint_id' => $endpoint->id, 'property_id' => $property?->id, 'event' => WebhookEvent::from($event)->value,
                ]);
            }

            return $endpoint;
        });

        return [$endpoint, $secret];
    }
}
