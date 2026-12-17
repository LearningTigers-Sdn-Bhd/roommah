<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Actions\Webhooks\CreateWebhookEndpoint;
use App\Actions\Webhooks\DeleteWebhookEndpoint;
use App\Actions\Webhooks\RotateWebhookSecret;
use App\Actions\Webhooks\UpdateWebhookEndpoint;
use App\Http\Controllers\Controller;
use App\Http\Requests\Webhooks\AdminWebhookIndexRequest;
use App\Http\Requests\Webhooks\AdminWebhookStoreRequest;
use App\Http\Requests\Webhooks\WebhookEndpointRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Models\Webhooks\WebhookEndpoint;
use App\Services\Webhooks\AdminWebhookDirectory;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Platform admins add, edit and delete any property's endpoints and replace their secrets (D-055). */
final class AdminWebhookEndpointController extends Controller
{
    public function store(AdminWebhookStoreRequest $request, CreateWebhookEndpoint $create): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $property = $request->filled('property_id') ? Property::query()->findOrFail($request->integer('property_id')) : null;
        $input = $request->endpointInput();
        [$endpoint, $secret] = $create($actor, $property, $input['name'], $input['url'], $input['events'], $input['is_active']);
        $this->log($actor, $endpoint, 'webhook.admin-created');

        Toast::success(__('Endpoint added. Copy its secret now: it is not shown again.'));
        // Flash data stays out of the browser history, so Back cannot show the secret again.
        Inertia::flash('webhookSecret', $secret);

        return to_route('admin.webhooks.show', $endpoint);
    }

    public function show(AdminWebhookIndexRequest $request, WebhookEndpoint $webhookEndpoint, AdminWebhookDirectory $directory): Response
    {
        $filters = [...$request->deliveryFilters(), 'property' => null, 'endpoint' => $webhookEndpoint->id];
        $selected = $request->deliveryId();

        return Inertia::render('admin/webhooks/show', [
            'endpoint' => $directory->endpoint($webhookEndpoint),
            'stats' => $directory->stats($webhookEndpoint),
            'deliveries' => $directory->deliveries($filters, $request->perPage()),
            'filters' => ['status' => $filters['status']?->value, 'event' => $filters['event']?->value],
            'selectedDelivery' => $selected === null ? null : $directory->detail($selected, $webhookEndpoint->id),
            ...$directory->formOptions(),
        ]);
    }

    public function destroy(Request $request, WebhookEndpoint $webhookEndpoint, DeleteWebhookEndpoint $delete): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $delete($webhookEndpoint);
        $this->log($actor, $webhookEndpoint, 'webhook.admin-deleted');
        Toast::success(__(':name deleted.', ['name' => $webhookEndpoint->name]));

        return to_route('admin.webhooks.index');
    }

    public function update(WebhookEndpointRequest $request, WebhookEndpoint $webhookEndpoint, UpdateWebhookEndpoint $update): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $update($actor, $webhookEndpoint->property, $webhookEndpoint->id, $request->endpointInput());
        $this->log($actor, $webhookEndpoint, 'webhook.admin-updated');
        Toast::success(__('Endpoint saved.'));

        return back();
    }

    public function rotate(Request $request, WebhookEndpoint $webhookEndpoint, RotateWebhookSecret $rotate): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $secret = $rotate($actor, $webhookEndpoint->property, $webhookEndpoint->id);
        $this->log($actor, $webhookEndpoint, 'webhook.admin-secret-rotated');

        Toast::success(__('Secret replaced. Copy it now: it is not shown again.'));
        Inertia::flash('webhookSecret', $secret);

        return to_route('admin.webhooks.show', $webhookEndpoint);
    }

    private function log(User $actor, WebhookEndpoint $endpoint, string $event): void
    {
        activity()->performedOn($endpoint->property ?? $endpoint)->causedBy($actor)->withProperties(['endpoint_id' => $endpoint->id])->log($event);
    }
}
