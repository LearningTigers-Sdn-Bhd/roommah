<?php

declare(strict_types=1);

use App\Enums\Channels\ChannelAlertEvent;
use App\Features\ChannelManager;
use App\Jobs\Channels\PullChannelRevisionsJob;
use App\Models\Channels\ChannelAlert;
use Illuminate\Support\Facades\Queue;
use Laravel\Pennant\Feature;
use Tests\Support\ChannelTestHelper;
use Tests\Support\PropertyTestHelper;

function signChannexWebhook(string $body, ?int $timestamp = null, string $secret = 'wh-secret-primary', ?string $extraSignature = null): array
{
    $ts = (string) ($timestamp ?? now()->getTimestamp());
    $sig = hash_hmac('sha256', "{$ts}.{$body}", $secret);

    return [
        'x-hmac-timestamp' => $ts,
        'x-hmac-signature-256' => $extraSignature === null ? $sig : "{$extraSignature}, {$sig}",
    ];
}

test('channex webhook accepts valid signature, queues revision pull for booking events, and deduplicates open alerts', function () {
    config([
        'services.channex.webhook_secret' => 'wh-secret-primary',
        'services.channex.previous_webhook_secret' => 'wh-secret-old',
    ]);

    $property = PropertyTestHelper::createProperty();
    Feature::for($property)->activate(ChannelManager::class);
    $channelProperty = ChannelTestHelper::synced($property);

    Queue::fake();

    $bookingBody = json_encode([
        'event' => 'booking',
        'property_id' => $channelProperty->external_property_id,
        'payload' => ['booking_id' => 'bk-1', 'booking_revision_id' => 'rev-1'],
    ], JSON_THROW_ON_ERROR);

    $this->postJson(
        route('webhooks.channex'),
        json_decode($bookingBody, true),
        signChannexWebhook($bookingBody, extraSignature: 'stale-other-signature'),
    )->assertOk()->assertJson(['ok' => true]);

    Queue::assertPushed(PullChannelRevisionsJob::class, fn (PullChannelRevisionsJob $job): bool => $job->channelPropertyId === $channelProperty->id);

    $alertBody = json_encode([
        'event' => ChannelAlertEvent::BookingUnmappedRoom->value,
        'property_id' => $channelProperty->external_property_id,
        'payload' => ['booking_id' => 'bk-2', 'revision_id' => 'rev-2'],
    ], JSON_THROW_ON_ERROR);

    $this->postJson(route('webhooks.channex'), json_decode($alertBody, true), signChannexWebhook($alertBody, secret: 'wh-secret-old'))
        ->assertOk();
    $this->postJson(route('webhooks.channex'), json_decode($alertBody, true), signChannexWebhook($alertBody))
        ->assertOk();

    expect(ChannelAlert::query()->where('channel_property_id', $channelProperty->id)->count())->toBe(1);
});

test('channex webhook drops unknown or disabled properties with 200 and rejects invalid/stale signatures with 401', function () {
    config(['services.channex.webhook_secret' => 'wh-secret-primary', 'services.channex.previous_webhook_secret' => null]);

    $disabled = PropertyTestHelper::createProperty();
    $channelProperty = ChannelTestHelper::synced($disabled);

    Queue::fake();

    $unknownBody = json_encode(['event' => 'booking', 'property_id' => 'does-not-exist'], JSON_THROW_ON_ERROR);
    $this->postJson(route('webhooks.channex'), json_decode($unknownBody, true), signChannexWebhook($unknownBody))->assertOk();

    $disabledBody = json_encode(['event' => 'booking', 'property_id' => $channelProperty->external_property_id], JSON_THROW_ON_ERROR);
    $this->postJson(route('webhooks.channex'), json_decode($disabledBody, true), signChannexWebhook($disabledBody))->assertOk();

    Queue::assertNothingPushed();

    // Bad signature -> 401
    $this->postJson(route('webhooks.channex'), json_decode($disabledBody, true), [
        'x-hmac-timestamp' => (string) now()->getTimestamp(),
        'x-hmac-signature-256' => str_repeat('a', 64),
    ])->assertUnauthorized();

    // Timestamp > 5 minutes off -> 401
    $staleTs = now()->subMinutes(6)->getTimestamp();
    $this->postJson(route('webhooks.channex'), json_decode($disabledBody, true), signChannexWebhook($disabledBody, timestamp: $staleTs))
        ->assertUnauthorized();

    // Missing secret -> 401
    config(['services.channex.webhook_secret' => '']);
    $this->postJson(route('webhooks.channex'), json_decode($disabledBody, true), signChannexWebhook($disabledBody))
        ->assertUnauthorized();
});

test('unsigned query parameters cannot supply missing Channex webhook data', function (): void {
    config(['services.channex.webhook_secret' => 'wh-secret-primary']);
    $property = PropertyTestHelper::createProperty();
    Feature::for($property)->activate(ChannelManager::class);
    $channel = ChannelTestHelper::synced($property);
    Queue::fake();

    $this->postJson(route('webhooks.channex', ['event' => 'booking', 'property_id' => $channel->external_property_id]), [], signChannexWebhook('[]'))->assertOk();

    Queue::assertNotPushed(PullChannelRevisionsJob::class);
});
