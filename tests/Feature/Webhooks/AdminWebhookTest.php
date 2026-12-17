<?php

declare(strict_types=1);

use App\Actions\Webhooks\CreateWebhookEndpoint;
use App\Actions\Webhooks\DispatchWebhookEvent;
use App\Enums\Webhooks\WebhookDeliveryStatus;
use App\Enums\Webhooks\WebhookEvent;
use App\Integrations\Webhooks\HostResolver;
use App\Jobs\Webhooks\DeliverWebhookDelivery;
use App\Models\User;
use App\Models\Webhooks\WebhookDelivery;
use App\Models\Webhooks\WebhookEndpoint;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EInvoiceTestHelper;
use Tests\Support\FakeHostResolver;

beforeEach(function (): void {
    Queue::fake();
    $resolver = new FakeHostResolver;
    $resolver->answers = ['hooks.example.test' => ['93.184.216.34']];
    app()->instance(HostResolver::class, $resolver);
    $this->admin = User::factory()->admin()->withTwoFactor()->create();
});

/** @return array{0: WebhookEndpoint, 1: WebhookDelivery} */
function adminWebhookWorld(): array
{
    [$property] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    [$endpoint] = app(CreateWebhookEndpoint::class)($manager, $property, 'n8n', 'https://hooks.example.test/roommah', ['einvoice.validated']);
    app(DispatchWebhookEvent::class)($property, WebhookEvent::EInvoiceValidated, 'einvoice:1:valid', ['submission_id' => 1, 'status' => 'valid']);

    return [$endpoint, WebhookDelivery::query()->where('property_id', $property->id)->firstOrFail()];
}

test('only platform admins open the webhook page', function (): void {
    $this->get(route('admin.webhooks.index'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('admin.webhooks.index'))->assertNotFound();
});

test('the endpoint page lists every property and filters by search, state and property', function (): void {
    [$endpointA] = adminWebhookWorld();
    [$endpointB] = adminWebhookWorld();
    $endpointA->update(['name' => 'Accounting', 'failing_since' => now()]);

    $this->actingAs($this->admin)->get(route('admin.webhooks.index'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/webhooks/index')->has('endpoints.data', 2)->has('properties', 2)
        ->where('endpoints.data.0.events', ['einvoice.validated'])->missing('endpoints.data.0.secret'));

    foreach ([['search' => 'account'], ['state' => 'failing'], ['property' => $endpointA->property_id]] as $query) {
        $this->actingAs($this->admin)->get(route('admin.webhooks.index', $query))->assertInertia(fn (Assert $page) => $page
            ->has('endpoints.data', 1)->where('endpoints.data.0.id', $endpointA->id));
    }
    $this->actingAs($this->admin)->get(route('admin.webhooks.index', ['search' => '%']))
        ->assertInertia(fn (Assert $page) => $page->has('endpoints.data', 0));
    expect($endpointB->id)->not->toBe($endpointA->id);
});

test('the delivery page filters and shows one delivery with its payload', function (): void {
    [, $deliveryA] = adminWebhookWorld();
    [$endpointB] = adminWebhookWorld();
    $deliveryA->update(['status' => WebhookDeliveryStatus::Failed]);

    $this->actingAs($this->admin)->get(route('admin.webhooks.deliveries'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/webhooks/deliveries')->has('deliveries.data', 2)->where('selectedDelivery', null));

    foreach ([['status' => 'failed'], ['property' => $deliveryA->property_id], ['endpoint' => $deliveryA->webhook_endpoint_id]] as $query) {
        $this->actingAs($this->admin)->get(route('admin.webhooks.deliveries', $query))->assertInertia(fn (Assert $page) => $page
            ->has('deliveries.data', 1)->where('deliveries.data.0.id', $deliveryA->id));
    }
    $this->actingAs($this->admin)->get(route('admin.webhooks.deliveries', ['delivery' => $deliveryA->id]))
        ->assertInertia(fn (Assert $page) => $page->where('selectedDelivery.id', $deliveryA->id)
            ->where('selectedDelivery.payload.event', 'einvoice.validated')->where('selectedDelivery.tries', []));
    $this->actingAs(User::factory()->create())->get(route('admin.webhooks.deliveries'))->assertNotFound();
    expect($endpointB->id)->toBeInt();
});

test('an admin switches an endpoint off and on, and turning it on clears the automatic disable', function (): void {
    [$endpoint] = adminWebhookWorld();
    $endpoint->update(['is_active' => false, 'disabled_at' => now(), 'disabled_reason' => 'Too many failures']);

    $this->actingAs($this->admin)->put(route('admin.webhooks.active.update', $endpoint), ['is_active' => true])->assertRedirect();
    $endpoint->refresh();
    expect($endpoint->is_active)->toBeTrue()->and($endpoint->disabled_reason)->toBeNull()->and($endpoint->subscribedEvents())->toBe(['einvoice.validated']);

    $this->actingAs($this->admin)->put(route('admin.webhooks.active.update', $endpoint), ['is_active' => false])->assertRedirect();
    expect($endpoint->refresh()->is_active)->toBeFalse();
});

test('an admin sends a test event and retries a failed delivery, but not a delivered one', function (): void {
    [$endpoint, $delivery] = adminWebhookWorld();

    $this->actingAs($this->admin)->post(route('admin.webhooks.test', $endpoint))->assertRedirect();
    expect(WebhookDelivery::query()->where('is_test', true)->count())->toBe(1);

    $delivery->update(['status' => WebhookDeliveryStatus::Failed]);
    $this->actingAs($this->admin)->post(route('admin.webhooks.deliveries.retry', $delivery))->assertRedirect();
    expect($delivery->refresh()->status)->toBe(WebhookDeliveryStatus::Pending);
    Queue::assertPushed(DeliverWebhookDelivery::class);

    $delivery->update(['status' => WebhookDeliveryStatus::Delivered]);
    $this->actingAs($this->admin)->postJson(route('admin.webhooks.deliveries.retry', $delivery))->assertUnprocessable();
});

test('an admin adds, edits and re-keys an endpoint, seeing each secret once', function (): void {
    [$endpoint] = adminWebhookWorld();
    $input = ['name' => 'Books', 'url' => 'https://hooks.example.test/books', 'events' => ['einvoice.rejected']];

    $this->actingAs($this->admin)->post(route('admin.webhooks.store'), [...$input, 'property_id' => $endpoint->property_id])
        ->assertSessionHasNoErrors()->assertRedirect();
    $added = WebhookEndpoint::query()->where('name', 'Books')->firstOrFail();
    expect($added->property_id)->toBe($endpoint->property_id)->and($added->subscribedEvents())->toBe(['einvoice.rejected']);

    $this->actingAs($this->admin)->put(route('admin.webhooks.update', $added), [...$input, 'name' => 'Ledger', 'is_active' => true])->assertRedirect();
    expect($added->refresh()->name)->toBe('Ledger');

    $old = $added->secret;
    $this->actingAs($this->admin)->post(route('admin.webhooks.rotate-secret', $added))->assertRedirect();
    expect($added->refresh()->secret)->not->toBe($old);

    foreach ([User::factory()->admin()->create(), User::factory()->create()] as $user) {
        $this->actingAs($user)->postJson(route('admin.webhooks.store'), [...$input, 'property_id' => $endpoint->property_id])->assertClientError();
        $this->actingAs($user)->putJson(route('admin.webhooks.update', $added), $input)->assertClientError();
        $this->actingAs($user)->postJson(route('admin.webhooks.rotate-secret', $added))->assertClientError();
    }
    expect(WebhookEndpoint::query()->count())->toBe(2);
});

test('the endpoint page shows its own deliveries, and a test can carry a subscribed event', function (): void {
    [$endpoint, $delivery] = adminWebhookWorld();
    [, $other] = adminWebhookWorld();

    $this->actingAs($this->admin)->get(route('admin.webhooks.show', [$endpoint, 'delivery' => $other->id]))->assertInertia(fn (Assert $page) => $page
        ->component('admin/webhooks/show')->has('deliveries.data', 1)->where('deliveries.data.0.id', $delivery->id)
        ->where('selectedDelivery', null)->missing('endpoint.secret'));

    $this->actingAs($this->admin)->post(route('admin.webhooks.test', $endpoint), ['event' => 'einvoice.validated'])->assertRedirect();
    expect(WebhookDelivery::query()->where('is_test', true)->firstOrFail()->event)->toBe(WebhookEvent::EInvoiceValidated);
    $this->actingAs($this->admin)->postJson(route('admin.webhooks.test', $endpoint), ['event' => 'einvoice.rejected'])->assertUnprocessable();
});

test('an all-properties endpoint hears every property and stays hidden from property staff', function (): void {
    [$own] = adminWebhookWorld();
    $this->actingAs($this->admin)->post(route('admin.webhooks.store'), [
        'property_id' => '', 'name' => 'Everywhere', 'url' => 'https://hooks.example.test/all', 'events' => ['einvoice.validated'],
    ])->assertSessionHasNoErrors();
    $global = WebhookEndpoint::query()->whereNull('property_id')->firstOrFail();

    app(DispatchWebhookEvent::class)($own->property, WebhookEvent::EInvoiceValidated, 'einvoice:9:valid', []);
    $delivery = WebhookDelivery::query()->where('webhook_endpoint_id', $global->id)->firstOrFail();
    expect($delivery->property_id)->toBe($own->property_id);

    [$manager] = EInvoiceTestHelper::staff($own->property);
    $this->actingAs($manager)->get(route('settings.webhooks.deliveries.show', [$own->property, $delivery->id]))->assertNotFound();

    $this->actingAs($this->admin)->post(route('admin.webhooks.test', $global))->assertRedirect();
    $this->actingAs($this->admin)->get(route('admin.webhooks.show', $global))
        ->assertInertia(fn (Assert $page) => $page->where('endpoint.propertyName', 'All properties')->has('deliveries.data', 2));
});

test('deleting an endpoint stops it and keeps its delivery history', function (): void {
    [$endpoint, $delivery] = adminWebhookWorld();

    $this->actingAs(User::factory()->admin()->create())->deleteJson(route('admin.webhooks.destroy', $endpoint))->assertForbidden();
    $this->actingAs($this->admin)->delete(route('admin.webhooks.destroy', $endpoint))->assertRedirect(route('admin.webhooks.index'));

    $this->actingAs($this->admin)->get(route('admin.webhooks.show', $endpoint->id))->assertNotFound();
    $this->actingAs($this->admin)->get(route('admin.webhooks.index'))->assertInertia(fn (Assert $page) => $page->has('endpoints.data', 0));
    app(DispatchWebhookEvent::class)($endpoint->property, WebhookEvent::EInvoiceValidated, 'einvoice:2:valid', []);
    expect(WebhookDelivery::query()->count())->toBe(1)->and($delivery->endpoint()->first()?->is_active)->toBeFalse();
});

test('webhook writes need an admin with two-factor, and a plain user is refused', function (): void {
    [$endpoint, $delivery] = adminWebhookWorld();
    $cases = [[User::factory()->admin()->create(), 403], [User::factory()->create(), 404]];

    foreach ($cases as [$user, $status]) {
        $this->actingAs($user)->putJson(route('admin.webhooks.active.update', $endpoint), ['is_active' => false])->assertStatus($status);
        $this->actingAs($user)->postJson(route('admin.webhooks.test', $endpoint))->assertStatus($status);
        $this->actingAs($user)->postJson(route('admin.webhooks.deliveries.retry', $delivery))->assertStatus($status);
    }
    expect($endpoint->refresh()->is_active)->toBeTrue();
});
