<?php

declare(strict_types=1);

use App\Actions\Webhooks\CreateWebhookEndpoint;
use App\Actions\Webhooks\DispatchWebhookEvent;
use App\Actions\Webhooks\RotateWebhookSecret;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Webhooks\WebhookDeliveryStatus;
use App\Enums\Webhooks\WebhookEvent;
use App\Exceptions\ActionRefused;
use App\Integrations\Webhooks\HostResolver;
use App\Jobs\Webhooks\DeliverWebhookDelivery;
use App\Models\Property\Property;
use App\Models\User;
use App\Models\Webhooks\WebhookDelivery;
use App\Models\Webhooks\WebhookEndpoint;
use App\Services\Webhooks\WebhookSigner;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\EInvoiceTestHelper;
use Tests\Support\FakeHostResolver;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Queue::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-14 16:15:00', 'UTC'));
    $this->resolver = new FakeHostResolver;
    $this->resolver->answers = ['hooks.example.test' => ['93.184.216.34']];
    app()->instance(HostResolver::class, $this->resolver);
});

/** @return array{0: Property, 1: User, 2: WebhookEndpoint, 3: string} */
function endpointFor(string $url = 'https://hooks.example.test/roommah', array $events = ['einvoice.validated']): array
{
    [$property] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    [$endpoint, $secret] = app(CreateWebhookEndpoint::class)($manager, $property, 'n8n', $url, $events);

    return [$property, $manager, $endpoint, $secret];
}

function runDelivery(int $deliveryId): void
{
    app()->call([new DeliverWebhookDelivery($deliveryId), 'handle']);
}

function queueEvent(Property $property, string $subject = 'einvoice:1:valid'): WebhookDelivery
{
    app(DispatchWebhookEvent::class)($property, WebhookEvent::EInvoiceValidated, $subject, ['submission_id' => 1, 'status' => 'valid']);

    return WebhookDelivery::query()->where('property_id', $property->id)->orderByDesc('id')->firstOrFail();
}

it('refuses a non-https URL, and a host that points to a private address, when saving', function (): void {
    [$property, $manager] = endpointFor();

    expect(fn () => app(CreateWebhookEndpoint::class)($manager, $property, 'x', 'http://hooks.example.test/a', ['einvoice.validated']))
        ->toThrow(ActionRefused::class, 'https');

    $this->resolver->answers['internal.example.test'] = ['10.1.2.3'];
    expect(fn () => app(CreateWebhookEndpoint::class)($manager, $property, 'x', 'https://internal.example.test/a', ['einvoice.validated']))
        ->toThrow(ActionRefused::class, 'private');

    $this->resolver->answers['metadata.example.test'] = ['169.254.169.254'];
    $this->resolver->answers['cgnat.example.test'] = ['100.64.0.9'];
    $this->resolver->answers['v6loop.example.test'] = ['::1'];
    foreach (['metadata', 'cgnat', 'v6loop'] as $host) {
        expect(fn () => app(CreateWebhookEndpoint::class)($manager, $property, 'x', "https://{$host}.example.test/a", ['einvoice.validated']))
            ->toThrow(ActionRefused::class);
    }
});

it('refuses at send time when DNS now points the host at a private address, and sends nothing', function (): void {
    [$property, , $endpoint] = endpointFor();
    $delivery = queueEvent($property);

    $this->resolver->answers['hooks.example.test'] = ['10.0.0.5'];
    runDelivery($delivery->id);

    expect($delivery->refresh()->status)->toBe(WebhookDeliveryStatus::Failed)
        ->and($delivery->error)->toBe('address_not_allowed');
    Http::assertNothingSent();
});

it('does not follow a redirect to an internal address', function (): void {
    [$property] = endpointFor();
    $delivery = queueEvent($property);
    Http::fake([
        'hooks.example.test/*' => Http::response('', 302, ['Location' => 'https://169.254.169.254/latest/meta-data/']),
    ]);

    runDelivery($delivery->id);

    expect($delivery->refresh()->status)->toBe(WebhookDeliveryStatus::Retrying)
        ->and($delivery->response_status)->toBe(302);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://hooks.example.test/'));
});

it('signs a retry with the endpoint\'s current secret, not the one it had at the first try', function (): void {
    [$property, $manager, $endpoint, $oldSecret] = endpointFor();
    $delivery = queueEvent($property);
    Http::fake(['hooks.example.test/*' => Http::sequence()->push('', 500)->push('', 200)]);

    runDelivery($delivery->id);
    expect($delivery->refresh()->status)->toBe(WebhookDeliveryStatus::Retrying);

    $newSecret = app(RotateWebhookSecret::class)($manager, $property, $endpoint->id);
    expect($newSecret)->not->toBe($oldSecret);
    $this->travel(2)->hours();
    runDelivery($delivery->id);

    expect($delivery->refresh()->status)->toBe(WebhookDeliveryStatus::Delivered);
    Http::assertSentCount(2);
    Http::assertSent(function (Request $request) use ($newSecret): bool {
        $timestamp = $request->header(WebhookSigner::TIMESTAMP_HEADER)[0];
        $expected = 'v1='.hash_hmac('sha256', $timestamp.'.'.$request->body(), $newSecret);

        return $request->header(WebhookSigner::SIGNATURE_HEADER)[0] === $expected;
    });
});

it('sends the agreed payload keys and nothing else', function (): void {
    [$property] = endpointFor();
    $delivery = queueEvent($property);
    Http::fake(['hooks.example.test/*' => Http::response('', 200)]);

    runDelivery($delivery->id);

    Http::assertSent(function (Request $request): bool {
        $body = json_decode($request->body(), true, flags: JSON_THROW_ON_ERROR);

        // The contract is the set of keys. PostgreSQL keeps the payload as jsonb, which does not keep key order.
        return sortedKeys($body) === ['data', 'event', 'id', 'occurred_at', 'property', 'test', 'version']
            && sortedKeys($body['property']) === ['code', 'name', 'timezone']
            && sortedKeys($body['data']) === ['status', 'submission_id']
            && $body['event'] === 'einvoice.validated'
            && $body['version'] === 1
            && $body['test'] === false;
    });
});

it('records each try, stops at a refusal, and never edits or deletes a try', function (): void {
    [$property] = endpointFor();
    $delivery = queueEvent($property);
    Http::fake(['hooks.example.test/*' => Http::response('{"error":"no"}', 404)]);

    runDelivery($delivery->id);

    expect($delivery->refresh()->status)->toBe(WebhookDeliveryStatus::Refused)
        ->and($delivery->attempts)->toBe(1);
    $attempt = DB::table('webhook_delivery_attempts')->where('webhook_delivery_id', $delivery->id)->sole();
    expect($attempt->response_status)->toBe(404);

    expect(fn () => DB::transaction(fn () => DB::table('webhook_delivery_attempts')->where('id', $attempt->id)->update(['response_status' => 200])))
        ->toThrow(Exception::class, 'append-only');
    expect(fn () => DB::transaction(fn () => DB::table('webhook_delivery_attempts')->where('id', $attempt->id)->delete()))
        ->toThrow(Exception::class, 'append-only');
});

it('makes one delivery per event and endpoint, however often the same fact is announced', function (): void {
    [$property] = endpointFor();
    queueEvent($property, 'einvoice:9:valid');
    queueEvent($property, 'einvoice:9:valid');

    expect(WebhookDelivery::query()->where('property_id', $property->id)->count())->toBe(1);
});

it('turns an endpoint off after three days without a success, and shows why', function (): void {
    [$property, , $endpoint] = endpointFor();
    $endpoint->update(['failing_since' => now()->subDays(4)]);
    $delivery = queueEvent($property);
    Http::fake(['hooks.example.test/*' => Http::response('', 500)]);

    runDelivery($delivery->id);

    expect($endpoint->refresh()->is_active)->toBeFalse()
        ->and($endpoint->disabled_reason)->toContain('3 days');
});

it('stores the secret encrypted, and never shows it in JSON', function (): void {
    [, , $endpoint, $secret] = endpointFor();

    expect(json_encode($endpoint->fresh(), JSON_THROW_ON_ERROR))->not->toContain($secret)
        ->and(DB::table('webhook_endpoints')->where('id', $endpoint->id)->value('secret'))->not->toBe($secret);
});

it('answers 403 to a role without settings.manage, and 404 to another property\'s endpoint', function (): void {
    [$property, $manager, $endpoint] = endpointFor();
    $desk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    [$other] = EInvoiceTestHelper::property();
    $foreignManager = PropertyTestHelper::addStaff($other, DefaultRoleEnum::Owner);

    $this->actingAs($desk)->get(route('settings.webhooks.index', $property))->assertForbidden();
    $this->actingAs($manager)->post(route('settings.webhooks.test', [$property, $endpoint->id]))->assertRedirect();
    $this->actingAs($foreignManager)->post(route('settings.webhooks.rotate', [$other, $endpoint->id]))->assertNotFound();
    $this->actingAs($manager)->post('/p/'.$property->code.'/settings/webhooks/endpoints/abc/rotate')->assertNotFound();
    $this->actingAs($manager)->post('/p/'.$property->code.'/settings/webhooks/endpoints/99999999999999999999/rotate')->assertNotFound();
});

it('sends a test event with made-up data and marks it as a test', function (): void {
    [$property, $manager, $endpoint] = endpointFor();
    $this->actingAs($manager)->post(route('settings.webhooks.test', [$property, $endpoint->id]))->assertRedirect();

    $test = WebhookDelivery::query()->where('is_test', true)->sole();
    expect($test->event)->toBe(WebhookEvent::Test)
        ->and($test->payload['test'])->toBeTrue()
        ->and($test->payload['data']['document_number'])->toBe('TEST-0001');
});

it('prunes delivery logs older than thirty days with their tries', function (): void {
    [$property, , $endpoint] = endpointFor();
    $old = WebhookDelivery::query()->forceCreate([
        'property_id' => $property->id, 'webhook_endpoint_id' => $endpoint->id, 'event' => WebhookEvent::EInvoiceValidated,
        'event_id' => 'evt_old', 'payload' => ['id' => 'evt_old'], 'is_test' => false,
        'status' => WebhookDeliveryStatus::Delivered, 'attempts' => 1,
    ]);
    DB::table('webhook_delivery_attempts')->insert(['webhook_delivery_id' => $old->id, 'attempt' => 1, 'response_status' => 200, 'duration_ms' => 5, 'attempted_at' => now()->subDays(31)]);
    DB::table('webhook_deliveries')->where('id', $old->id)->update(['created_at' => now()->subDays(31), 'updated_at' => now()->subDays(31)]);
    $recent = queueEvent($property, 'einvoice:recent');

    $this->artisan('webhooks:prune')->assertSuccessful();

    expect(WebhookDelivery::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and(WebhookDelivery::query()->whereKey($recent->id)->exists())->toBeTrue();
    expect(DB::table('webhook_delivery_attempts')->where('webhook_delivery_id', $old->id)->exists())->toBeFalse();
});

/** @return list<string> */
function sortedKeys(array $value): array
{
    $keys = array_keys($value);
    sort($keys);

    return $keys;
}
