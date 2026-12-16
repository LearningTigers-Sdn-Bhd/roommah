<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Actions\Webhooks\RetryWebhookDelivery;
use App\Actions\Webhooks\SendTestWebhook;
use App\Actions\Webhooks\UpdateWebhookEndpoint;
use App\Enums\Webhooks\WebhookDeliveryStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Webhooks\AdminWebhookActiveRequest;
use App\Http\Requests\Webhooks\AdminWebhookIndexRequest;
use App\Models\User;
use App\Models\Webhooks\WebhookDelivery;
use App\Models\Webhooks\WebhookEndpoint;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform admins see every property's webhook endpoints and deliveries, switch an endpoint off or on, send a test
 * and send a failed delivery again. Creating endpoints and secrets stay with each property's staff (D-039).
 */
final class AdminWebhookController extends Controller
{
    public function index(AdminWebhookIndexRequest $request): Response
    {
        $status = $request->status();

        $endpoints = WebhookEndpoint::query()->with('property:id,code,name')->orderBy('property_id')->orderBy('id')->limit(500)->get()
            ->map(static fn (WebhookEndpoint $endpoint): array => [
                'id' => $endpoint->id,
                'name' => $endpoint->name,
                'url' => $endpoint->url,
                'isActive' => $endpoint->is_active,
                'disabledReason' => $endpoint->disabled_reason,
                'failingSince' => $endpoint->failing_since?->toIso8601String(),
                'propertyCode' => $endpoint->property->code,
                'propertyName' => $endpoint->property->name,
            ]);

        $deliveries = WebhookDelivery::query()
            ->with(['property:id,code,name', 'endpoint:id,name'])
            ->when($status !== null, static fn ($query) => $query->where('status', $status->value))
            ->select(['id', 'property_id', 'webhook_endpoint_id', 'event', 'is_test', 'status', 'attempts', 'response_status', 'error', 'created_at'])
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(static fn (WebhookDelivery $delivery): array => [
                'id' => $delivery->id,
                'event' => $delivery->event->label(),
                'isTest' => $delivery->is_test,
                'status' => $delivery->status->value,
                'attempts' => $delivery->attempts,
                'responseStatus' => $delivery->response_status,
                'error' => $delivery->error,
                'createdAt' => $delivery->created_at?->toIso8601String(),
                'endpointName' => $delivery->endpoint->name,
                'propertyCode' => $delivery->property->code,
                'propertyName' => $delivery->property->name,
            ]);

        return Inertia::render('admin/webhooks/index', [
            'endpoints' => $endpoints,
            'deliveries' => $deliveries,
            'filters' => ['status' => $status?->value],
            'statuses' => array_map(
                static fn (WebhookDeliveryStatus $item): array => ['value' => $item->value, 'label' => ucfirst($item->value)],
                WebhookDeliveryStatus::cases(),
            ),
        ]);
    }

    public function active(AdminWebhookActiveRequest $request, WebhookEndpoint $webhookEndpoint, UpdateWebhookEndpoint $update): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $active = $request->boolean('is_active');

        $update($actor, $webhookEndpoint->property, $webhookEndpoint->id, [
            'name' => $webhookEndpoint->name,
            'url' => $webhookEndpoint->url,
            'events' => array_values($webhookEndpoint->subscribedEvents()),
            'is_active' => $active,
        ]);
        activity()->performedOn($webhookEndpoint->property)->causedBy($actor)->withProperties(['endpoint_id' => $webhookEndpoint->id, 'active' => $active])->log('webhook.admin-switched');

        Toast::success($active ? __(':name turned on.', ['name' => $webhookEndpoint->name]) : __(':name turned off.', ['name' => $webhookEndpoint->name]));

        return back();
    }

    public function test(Request $request, WebhookEndpoint $webhookEndpoint, SendTestWebhook $test): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $test($actor, $webhookEndpoint->property, $webhookEndpoint->id);
        Toast::success(__('Test event queued.'));

        return back();
    }

    public function retry(Request $request, WebhookDelivery $webhookDelivery, RetryWebhookDelivery $retry): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $retry($actor, $webhookDelivery->property, $webhookDelivery->id);
        Toast::success(__('Delivery sent again.'));

        return back();
    }
}
