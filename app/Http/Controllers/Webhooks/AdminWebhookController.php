<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Actions\Webhooks\RetryWebhookDelivery;
use App\Actions\Webhooks\SendTestWebhook;
use App\Actions\Webhooks\UpdateWebhookEndpoint;
use App\Enums\Webhooks\WebhookDeliveryStatus;
use App\Enums\Webhooks\WebhookEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Webhooks\AdminWebhookActiveRequest;
use App\Http\Requests\Webhooks\AdminWebhookIndexRequest;
use App\Http\Requests\Webhooks\AdminWebhookTestRequest;
use App\Models\User;
use App\Models\Webhooks\WebhookDelivery;
use App\Models\Webhooks\WebhookEndpoint;
use App\Services\Webhooks\AdminWebhookDirectory;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform admins see every property's webhook endpoints and deliveries, switch an endpoint off or on, send a test
 * and send a failed delivery again. Creating and editing are in AdminWebhookEndpointController.
 */
final class AdminWebhookController extends Controller
{
    public function index(AdminWebhookIndexRequest $request, AdminWebhookDirectory $directory): Response
    {
        $filters = $request->endpointFilters();

        return Inertia::render('admin/webhooks/index', [
            'endpoints' => $directory->endpoints($filters, $request->perPage()),
            'filters' => $filters,
            'properties' => $directory->propertyOptions(),
            ...$directory->formOptions(),
        ]);
    }

    public function deliveries(AdminWebhookIndexRequest $request, AdminWebhookDirectory $directory): Response
    {
        $filters = $request->deliveryFilters();
        $selected = $request->deliveryId();

        return Inertia::render('admin/webhooks/deliveries', [
            'deliveries' => $directory->deliveries($filters, $request->perPage()),
            'filters' => [
                'status' => $filters['status']?->value,
                'event' => $filters['event']?->value,
                'property' => $filters['property'],
                'endpoint' => $filters['endpoint'],
            ],
            'endpoints' => $directory->endpointOptions(),
            'statuses' => array_map(
                static fn (WebhookDeliveryStatus $item): array => ['value' => $item->value, 'label' => ucfirst($item->value)],
                WebhookDeliveryStatus::cases(),
            ),
            'events' => array_map(
                static fn (WebhookEvent $item): array => ['value' => $item->value, 'label' => $item->label()],
                WebhookEvent::cases(),
            ),
            'selectedDelivery' => $selected === null ? null : $directory->detail($selected),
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
        activity()->performedOn($webhookEndpoint->property ?? $webhookEndpoint)->causedBy($actor)->withProperties(['endpoint_id' => $webhookEndpoint->id, 'active' => $active])->log('webhook.admin-switched');

        Toast::success($active ? __(':name turned on.', ['name' => $webhookEndpoint->name]) : __(':name turned off.', ['name' => $webhookEndpoint->name]));

        return back();
    }

    public function test(AdminWebhookTestRequest $request, WebhookEndpoint $webhookEndpoint, SendTestWebhook $test): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $test($actor, $webhookEndpoint->property, $webhookEndpoint->id, $request->event());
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
