<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Actions\Webhooks\RetryWebhookDelivery;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\User;
use App\Models\Webhooks\WebhookDelivery;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final class WebhookDeliveryController extends Controller
{
    public function index(Property $property): InertiaResponse
    {
        $deliveries = $this->own($property)
            ->select(['id', 'webhook_endpoint_id', 'event', 'event_id', 'is_test', 'status', 'attempts', 'response_status', 'error', 'delivered_at', 'created_at'])
            ->orderByDesc('id')->paginate(25);

        return Inertia::render('settings/webhooks/deliveries', ['deliveries' => $deliveries, 'property' => ['code' => $property->code]]);
    }

    public function show(Property $property, string $delivery): InertiaResponse
    {
        $record = $this->find($property, $delivery);

        // The payload is what was sent. The page shows the attempts, not the secret or the request headers.
        return Inertia::render('settings/webhooks/delivery', [
            'delivery' => $record->only(['id', 'event', 'event_id', 'is_test', 'status', 'attempts', 'response_status', 'error', 'delivered_at']),
            'attempts' => $record->attempts()->orderBy('attempt')->get(['attempt', 'response_status', 'error', 'duration_ms', 'attempted_at']),
        ]);
    }

    public function retry(Property $property, string $delivery, RetryWebhookDelivery $retry): RedirectResponse
    {
        /** @var User $actor */
        $actor = request()->user();
        $retry($actor, $property, $this->find($property, $delivery)->id);
        Toast::success(__('Delivery sent again.'));

        return to_route('settings.webhooks.deliveries.show', [$property, $delivery]);
    }

    /**
     * Deliveries of this property's own endpoints. An all-properties endpoint belongs to the platform.
     *
     * @return Builder<WebhookDelivery>
     */
    private function own(Property $property): Builder
    {
        return WebhookDelivery::query()->where('property_id', $property->id)
            ->whereHas('endpoint', fn (Builder $endpoint) => $endpoint->where('property_id', $property->id));
    }

    private function find(Property $property, string $delivery): WebhookDelivery
    {
        return $this->own($property)
            ->whereKey(filter_var($delivery, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0)->firstOrFail();
    }
}
