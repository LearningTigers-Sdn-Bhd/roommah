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

test('the page lists endpoints and deliveries of every property and filters by status', function (): void {
    [$endpointA, $deliveryA] = adminWebhookWorld();
    [$endpointB] = adminWebhookWorld();
    $deliveryA->update(['status' => WebhookDeliveryStatus::Failed]);

    $this->actingAs($this->admin)->get(route('admin.webhooks.index'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/webhooks/index')->has('endpoints', 2)->has('deliveries.data', 2)
        ->missing('endpoints.0.secret'));

    $this->actingAs($this->admin)->get(route('admin.webhooks.index', ['status' => 'failed']))
        ->assertInertia(fn (Assert $page) => $page->has('deliveries.data', 1)->where('deliveries.data.0.id', $deliveryA->id));
    expect([$endpointA->id, $endpointB->id])->each->toBeInt();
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
