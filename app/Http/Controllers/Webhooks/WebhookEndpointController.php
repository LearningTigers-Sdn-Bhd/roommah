<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Actions\Webhooks\CreateWebhookEndpoint;
use App\Actions\Webhooks\RotateWebhookSecret;
use App\Actions\Webhooks\SendTestWebhook;
use App\Actions\Webhooks\UpdateWebhookEndpoint;
use App\Enums\Webhooks\WebhookEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Webhooks\WebhookEndpointRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Models\Webhooks\WebhookEndpoint;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final class WebhookEndpointController extends Controller
{
    public function index(Property $property): InertiaResponse
    {
        $endpoints = WebhookEndpoint::query()->where('property_id', $property->id)->orderBy('id')->get()
            ->map(fn (WebhookEndpoint $endpoint): array => [
                'id' => $endpoint->id,
                'name' => $endpoint->name,
                'url' => $endpoint->url,
                'is_active' => $endpoint->is_active,
                'disabled_reason' => $endpoint->disabled_reason,
                'events' => $endpoint->subscribedEvents(),
            ]);

        return Inertia::render('settings/webhooks/index', [
            'property' => ['code' => $property->code],
            'endpoints' => $endpoints,
            'events' => array_map(fn (WebhookEvent $event): array => ['value' => $event->value, 'label' => $event->label()], WebhookEvent::subscribable()),
        ]);
    }

    public function store(WebhookEndpointRequest $request, Property $property, CreateWebhookEndpoint $create): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        [, $secret] = $create($actor, $property, (string) $request->validated('name'), (string) $request->validated('url'), array_values((array) $request->validated('events')));
        Toast::success(__('Endpoint added. Copy its secret now: it is not shown again.'));
        // Flash data stays out of the browser history, so Back cannot show the secret again.
        Inertia::flash('webhookSecret', $secret);

        return to_route('settings.webhooks.index', $property);
    }

    public function update(WebhookEndpointRequest $request, Property $property, string $endpoint, UpdateWebhookEndpoint $update): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $update($actor, $property, (int) $endpoint, $request->endpointInput());
        Toast::success(__('Endpoint saved.'));

        return to_route('settings.webhooks.index', $property);
    }

    public function rotate(Property $property, string $endpoint, RotateWebhookSecret $rotate): RedirectResponse
    {
        $secret = $rotate(request()->user(), $property, (int) $endpoint);
        Toast::success(__('Secret replaced. Copy it now: it is not shown again.'));
        // Flash data stays out of the browser history, so Back cannot show the secret again.
        Inertia::flash('webhookSecret', $secret);

        return to_route('settings.webhooks.index', $property);
    }

    public function test(Property $property, string $endpoint, SendTestWebhook $test): RedirectResponse
    {
        $test(request()->user(), $property, (int) $endpoint);
        Toast::success(__('Test event queued.'));

        return to_route('settings.webhooks.index', $property);
    }
}
