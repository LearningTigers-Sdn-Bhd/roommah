<?php

declare(strict_types=1);

use App\Integrations\MillionSend\MillionSendTransport;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
});

test('millionsend transport sends full email payload and passes provider message id via SentMessage', function () {
    config()->set('services.millionsend.base_url', 'https://mail.example.test/api');
    config()->set('services.millionsend.api_key', 'test-api-key');

    Http::fake([
        'https://mail.example.test/api/emails' => Http::response(['id' => 'ms_msg_12345'], 200),
    ]);

    $capturedSent = null;
    Event::listen(MessageSent::class, function (MessageSent $event) use (&$capturedSent): void {
        $capturedSent = $event->sent;
    });

    Mail::mailer('millionsend')->send([], [], function ($message): void {
        $message->from('noreply@roommah.test', 'Roommah')
            ->to('guest@example.test', 'Guest User')
            ->cc('cc@example.test')
            ->bcc('bcc@example.test')
            ->replyTo('reply@example.test')
            ->subject('Welcome to Roommah')
            ->html('<p>Hello <strong>Guest</strong></p>')
            ->text('Hello Guest')
            ->attachData('pdf-bytes', 'invoice.pdf', ['mime' => 'application/pdf']);
    });

    $capturedRequest = null;
    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use (&$capturedRequest): bool {
        $capturedRequest = $request;

        return true;
    });

    expect($capturedRequest)->not->toBeNull();
    $data = $capturedRequest->data();

    expect($capturedRequest->url())->toBe('https://mail.example.test/api/emails')
        ->and($capturedRequest->hasHeader('Authorization', 'Bearer test-api-key'))->toBeTrue()
        ->and($data['from'])->toContain('noreply@roommah.test')
        ->and($data['to'])->toBe(['"Guest User" <guest@example.test>'])
        ->and($data['cc'])->toBe(['cc@example.test'])
        ->and($data['bcc'])->toBe(['bcc@example.test'])
        ->and($data['reply_to'])->toBe(['reply@example.test'])
        ->and($data['subject'])->toBe('Welcome to Roommah')
        ->and($data['html'])->toBe('<p>Hello <strong>Guest</strong></p>')
        ->and($data['text'])->toBe('Hello Guest')
        ->and($data['attachments'])->toHaveCount(1)
        ->and($data['attachments'][0]['filename'])->toBe('invoice.pdf')
        ->and($data['attachments'][0]['content'])->toBe(base64_encode('pdf-bytes'))
        ->and($data['attachments'][0]['content_type'])->toBe('application/pdf');

    expect($capturedSent)->not->toBeNull()
        ->and($capturedSent->getMessageId())->toBe('ms_msg_12345')
        ->and($capturedSent->getSymfonySentMessage()->getMessageId())->toBe('ms_msg_12345')
        ->and(MillionSendTransport::wasSuppressed($capturedSent->getSymfonySentMessage()))->toBeFalse();
});

test('millionsend marks all_recipients_suppressed 422 as suppressed without throwing or retrying', function () {
    config()->set('services.millionsend.base_url', 'https://mail.example.test');
    config()->set('services.millionsend.api_key', 'test-api-key');

    Http::fake([
        'https://mail.example.test/emails' => Http::response([
            'name' => 'all_recipients_suppressed',
            'message' => 'All recipients are on the suppression list.',
        ], 422),
    ]);

    $capturedSent = null;
    Event::listen(MessageSent::class, function (MessageSent $event) use (&$capturedSent): void {
        $capturedSent = $event->sent;
    });

    Mail::mailer('millionsend')->raw('Hello', function ($message): void {
        $message->to('bounced@example.test')->subject('Test');
    });

    Http::assertSentCount(1);
    expect($capturedSent)->not->toBeNull()
        ->and(MillionSendTransport::wasSuppressed($capturedSent->getSymfonySentMessage()))->toBeTrue();
});

test('millionsend throws on other errors with only status code and error name, never body, key, address or subject', function () {
    config()->set('services.millionsend.base_url', 'https://mail.example.test');
    config()->set('services.millionsend.api_key', 'super-secret-api-key');

    Http::fake([
        'https://mail.example.test/emails' => Http::response([
            'name' => 'validation_error',
            'message' => 'Sensitive body leak for secret@example.test with super-secret-api-key',
        ], 422),
    ]);

    try {
        Mail::mailer('millionsend')->raw('Body', function ($message): void {
            $message->to('secret@example.test')->subject('Private Subject');
        });
        $this->fail('Expected TransportException was not thrown.');
    } catch (TransportException $exception) {
        expect($exception->getMessage())->toBe('MillionSend 422: validation_error')
            ->and($exception->getMessage())->not->toContain('Sensitive body leak')
            ->and($exception->getMessage())->not->toContain('super-secret-api-key')
            ->and($exception->getMessage())->not->toContain('secret@example.test')
            ->and($exception->getMessage())->not->toContain('Private Subject');
    }

    Http::assertSentCount(1);
});

test('millionsend refuses redirects and does not retry server errors', function () {
    config()->set('services.millionsend.base_url', 'https://mail.example.test');
    config()->set('services.millionsend.api_key', 'test-api-key');

    Http::fake([
        'https://mail.example.test/emails' => Http::response('', 302, ['Location' => 'https://redirect.example.test/emails']),
    ]);

    expect(fn () => Mail::mailer('millionsend')->raw('Hello', function ($message): void {
        $message->to('guest@example.test')->subject('Hi');
    }))->toThrow(TransportException::class, 'MillionSend 302');

    Http::assertSentCount(1);
});

test('millionsend refuses to send from inside a database transaction', function () {
    config()->set('services.millionsend.base_url', 'https://mail.example.test');
    config()->set('services.millionsend.api_key', 'test-api-key');

    Http::fake();

    expect(fn () => DB::transaction(function (): void {
        Mail::mailer('millionsend')->raw('Hello', function ($message): void {
            $message->to('guest@example.test')->subject('In tx');
        });
    }))->toThrow(TransportException::class, 'inside a database transaction');

    Http::assertNothingSent();
});

test('millionsend fails loudly on missing url, missing key, or non-https url outside local and testing', function () {
    expect(fn () => new MillionSendTransport('', 'test-key', true))
        ->toThrow(InvalidArgumentException::class, 'MILLIONSEND_BASE_URL');

    expect(fn () => new MillionSendTransport('https://mail.example.test', '', true))
        ->toThrow(InvalidArgumentException::class, 'MILLIONSEND_API_KEY');

    expect(fn () => new MillionSendTransport('http://mail.example.test', 'test-key', true))
        ->toThrow(InvalidArgumentException::class, 'HTTPS');

    // HTTP is permitted in local/testing when requireHttps is false
    expect(new MillionSendTransport('http://localhost:3000', 'test-key', false))
        ->toBeInstanceOf(MillionSendTransport::class);
});
