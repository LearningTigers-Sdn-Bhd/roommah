<?php

declare(strict_types=1);

use App\Actions\NightAudit\RunNightAudit;
use App\Actions\Webhooks\CreateWebhookEndpoint;
use App\Enums\NightAudit\AuditTrigger;
use App\Enums\Webhooks\WebhookEvent;
use App\Integrations\Webhooks\HostResolver;
use App\Jobs\NightAudit\NotifyNightAuditResultJob;
use App\Models\Webhooks\WebhookDelivery;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeHostResolver;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

test('a completed audit is sent once to endpoints that listen', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    Queue::fake();
    $resolver = new FakeHostResolver;
    $resolver->answers = ['hooks.example.test' => ['93.184.216.34']];
    app()->instance(HostResolver::class, $resolver);
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10');
    $property = $ctx['property'];
    $owner = PropertyTestHelper::addStaff($property);
    app(CreateWebhookEndpoint::class)($owner, $property, 'n8n', 'https://hooks.example.test/a', [WebhookEvent::NightAuditCompleted->value]);
    app(RunNightAudit::class)($property, $ctx['businessDate']->id, AuditTrigger::Manual, $owner);
    $job = Queue::pushed(NotifyNightAuditResultJob::class)->sole();

    app()->call([$job, 'handle']);
    app()->call([$job, 'handle']);

    expect(WebhookDelivery::query()->sole()->payload['data']['night_audit']['business_date'])->toBe('2026-06-10');
});
