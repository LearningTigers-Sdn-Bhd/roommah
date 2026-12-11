<?php

declare(strict_types=1);

use App\Actions\Notifications\ApplyMailDeliveryEvent;
use App\Enums\Notifications\MailActorType;
use App\Enums\Notifications\MailStatus;
use App\Jobs\Notifications\RetryMailDeliveryEventJob;
use App\Models\Notifications\MailEvent;
use Illuminate\Support\Facades\Queue;

function signMillionSendWebhook(string $secret, string $id, int $timestamp, string $rawBody): string
{
    $key = base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret, true);

    return 'v1,'.base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$rawBody}", (string) $key, true));
}

test('millionsend webhook rejects missing secret, bad signature, missing headers and stale timestamps with 401', function () {
    $this->travelTo(now()->startOfSecond());

    $secret = 'whsec_'.base64_encode('test-webhook-signing-key-32bytes');
    $body = json_encode(['type' => 'email.delivered', 'data' => ['email_id' => 'ms_1']], JSON_THROW_ON_ERROR);
    $now = now()->getTimestamp();

    // Unset secret -> 401
    config()->set('services.millionsend.webhook_secret', '');
    $this->call('POST', '/webhooks/millionsend', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_ID' => 'msg_1',
        'HTTP_WEBHOOK_TIMESTAMP' => (string) $now,
        'HTTP_WEBHOOK_SIGNATURE' => signMillionSendWebhook($secret, 'msg_1', $now, $body),
    ], $body)->assertUnauthorized();

    config()->set('services.millionsend.webhook_secret', $secret);

    // Wrong signature -> 401
    $this->call('POST', '/webhooks/millionsend', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_ID' => 'msg_1',
        'HTTP_WEBHOOK_TIMESTAMP' => (string) $now,
        'HTTP_WEBHOOK_SIGNATURE' => 'v1,invalid-signature',
    ], $body)->assertUnauthorized();

    // Missing signature -> 401
    $this->call('POST', '/webhooks/millionsend', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_ID' => 'msg_1',
        'HTTP_WEBHOOK_TIMESTAMP' => (string) $now,
    ], $body)->assertUnauthorized();

    // Timestamp > 5 minutes old -> 401
    $stale = $now - 301;
    $this->call('POST', '/webhooks/millionsend', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_ID' => 'msg_1',
        'HTTP_WEBHOOK_TIMESTAMP' => (string) $stale,
        'HTTP_WEBHOOK_SIGNATURE' => signMillionSendWebhook($secret, 'msg_1', $stale, $body),
    ], $body)->assertUnauthorized();

    // Timestamp > 5 minutes in the future -> 401
    $future = $now + 301;
    $this->call('POST', '/webhooks/millionsend', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_ID' => 'msg_1',
        'HTTP_WEBHOOK_TIMESTAMP' => (string) $future,
        'HTTP_WEBHOOK_SIGNATURE' => signMillionSendWebhook($secret, 'msg_1', $future, $body),
    ], $body)->assertUnauthorized();
});

test('millionsend webhook applies valid transitions, ignores repeated or late events, and accepts strange bodies with 200', function () {
    $this->travelTo(now()->startOfSecond());

    $secret = 'whsec_'.base64_encode('test-webhook-signing-key-32bytes');
    config()->set('services.millionsend.webhook_secret', $secret);

    $row = MailEvent::query()->create([
        'actor_type' => MailActorType::System,
        'recipient' => 'guest@example.test',
        'recipient_hmac' => MailEvent::recipientHmac('guest@example.test'),
        'recipient_count' => 1,
        'subject' => 'Welcome',
        'status' => MailStatus::Sent,
        'provider_message_id' => 'ms_delivered_1',
        'sent_at' => now(),
    ]);

    $now = now()->getTimestamp();

    // 1. Sent -> Delivered (also tests key rotation with two space-separated signatures)
    $deliveredBody = json_encode(['type' => 'email.delivered', 'data' => ['email_id' => 'ms_delivered_1']], JSON_THROW_ON_ERROR);
    $validSig = signMillionSendWebhook($secret, 'wh_1', $now, $deliveredBody);
    $response = $this->call('POST', '/webhooks/millionsend', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_ID' => 'wh_1',
        'HTTP_WEBHOOK_TIMESTAMP' => (string) $now,
        'HTTP_WEBHOOK_SIGNATURE' => 'v1,old-key-sig '.$validSig,
    ], $deliveredBody);

    $response->assertOk();
    expect($response->headers->getCookies())->toBeEmpty()
        ->and($row->refresh()->status)->toBe(MailStatus::Delivered);

    // 2. Delivered -> Bounced with bounce reason
    $bouncedBody = json_encode([
        'type' => 'email.bounced',
        'data' => ['email_id' => 'ms_delivered_1', 'bounce' => ['message' => 'Mailbox full']],
    ], JSON_THROW_ON_ERROR);
    $this->call('POST', '/webhooks/millionsend', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_ID' => 'wh_2',
        'HTTP_WEBHOOK_TIMESTAMP' => (string) $now,
        'HTTP_WEBHOOK_SIGNATURE' => signMillionSendWebhook($secret, 'wh_2', $now, $bouncedBody),
    ], $bouncedBody)->assertOk();

    expect($row->refresh()->status)->toBe(MailStatus::Bounced)
        ->and($row->error)->toBe('Mailbox full');

    // 3. Late delivered event after bounced changes nothing
    $this->call('POST', '/webhooks/millionsend', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_ID' => 'wh_3',
        'HTTP_WEBHOOK_TIMESTAMP' => (string) $now,
        'HTTP_WEBHOOK_SIGNATURE' => signMillionSendWebhook($secret, 'wh_3', $now, $deliveredBody),
    ], $deliveredBody)->assertOk();

    expect($row->refresh()->status)->toBe(MailStatus::Bounced);

    // 4. Ignored event type answers 200
    $ignoredBody = json_encode(['type' => 'email.opened', 'data' => ['email_id' => 'ms_delivered_1']], JSON_THROW_ON_ERROR);
    $this->call('POST', '/webhooks/millionsend', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_ID' => 'wh_4',
        'HTTP_WEBHOOK_TIMESTAMP' => (string) $now,
        'HTTP_WEBHOOK_SIGNATURE' => signMillionSendWebhook($secret, 'wh_4', $now, $ignoredBody),
    ], $ignoredBody)->assertOk();

    // 5. Strange / malformed body answers 200, never 500
    $weirdBody = 'not-json-at-all{{{';
    $this->call('POST', '/webhooks/millionsend', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_ID' => 'wh_5',
        'HTTP_WEBHOOK_TIMESTAMP' => (string) $now,
        'HTTP_WEBHOOK_SIGNATURE' => signMillionSendWebhook($secret, 'wh_5', $now, $weirdBody),
    ], $weirdBody)->assertOk();
});

test('early webhook queues a retry job that applies the status once the mail log row is saved', function () {
    $this->travelTo(now()->startOfSecond());

    $secret = 'whsec_'.base64_encode('test-webhook-signing-key-32bytes');
    config()->set('services.millionsend.webhook_secret', $secret);

    Queue::fake();

    $now = now()->getTimestamp();
    $body = json_encode(['type' => 'email.delivered', 'data' => ['email_id' => 'ms_early_1']], JSON_THROW_ON_ERROR);

    $this->call('POST', '/webhooks/millionsend', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_ID' => 'wh_early',
        'HTTP_WEBHOOK_TIMESTAMP' => (string) $now,
        'HTTP_WEBHOOK_SIGNATURE' => signMillionSendWebhook($secret, 'wh_early', $now, $body),
    ], $body)->assertOk();

    Queue::assertPushed(RetryMailDeliveryEventJob::class, function (RetryMailDeliveryEventJob $job): bool {
        return $job->type === 'email.delivered'
            && $job->providerMessageId === 'ms_early_1'
            && $job->tries === 4;
    });

    // Save the mail log row, then run the retry job
    $row = MailEvent::query()->create([
        'actor_type' => MailActorType::System,
        'recipient' => 'early@example.test',
        'recipient_hmac' => MailEvent::recipientHmac('early@example.test'),
        'recipient_count' => 1,
        'subject' => 'Early',
        'status' => MailStatus::Sent,
        'provider_message_id' => 'ms_early_1',
        'sent_at' => now(),
    ]);

    app()->call([new RetryMailDeliveryEventJob('email.delivered', 'ms_early_1'), 'handle']);

    expect($row->refresh()->status)->toBe(MailStatus::Delivered);
});

test('bounce text is stored without the email addresses in it', function () {
    $event = MailEvent::query()->create([
        'actor_type' => MailActorType::System,
        'recipient' => 'guest@example.test',
        'recipient_hmac' => MailEvent::recipientHmac('guest@example.test'),
        'recipient_count' => 1,
        'subject' => 'Welcome',
        'status' => MailStatus::Sent,
        'provider_message_id' => 'msg_bounce_text',
        'sent_at' => now(),
    ]);

    app(ApplyMailDeliveryEvent::class)('email.bounced', 'msg_bounce_text', '550 5.1.1 <Guest@example.test>: user unknown');

    expect($event->refresh()->error)->toBe('550 5.1.1 <[email]>: user unknown')
        ->and($event->status)->toBe(MailStatus::Bounced);
});
