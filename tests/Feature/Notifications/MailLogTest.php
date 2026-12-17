<?php

declare(strict_types=1);

use App\Actions\Accounts\SendNewDeviceCode;
use App\Actions\BusinessDates\MakePropertyLive;
use App\Actions\Notifications\PruneMailEvents;
use App\Actions\Staff\IssueStaffInvitation;
use App\Enums\Notifications\MailActorType;
use App\Enums\Notifications\MailStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Notifications\MailEvent;
use App\Models\Platform\Activity;
use App\Models\Staff\Role;
use App\Models\User;
use App\Notifications\Accounts\NewDeviceCodeNotification;
use App\Notifications\Notifications\PropertyWentLiveNotification;
use App\Notifications\Staff\StaffInvitationNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mailer\Event\FailedMessageEvent;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;
use Tests\Support\PropertyTestHelper;

test('outgoing emails are logged with encrypted recipient, hmac, metadata and no internal headers', function () {
    $property = PropertyTestHelper::createProperty(live: false);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $admin = User::factory()->admin()->create();

    $sentHeaders = [];
    Event::listen(MessageSent::class, function (MessageSent $event) use (&$sentHeaders): void {
        foreach ($event->message->getHeaders()->all() as $header) {
            $sentHeaders[] = strtolower($header->getName());
        }
    });

    $this->actingAs($admin);
    app(MakePropertyLive::class)($admin, $property);

    $row = MailEvent::query()->latest('id')->first();
    $rawRecipient = DB::table('mail_events')->where('id', $row->id)->value('recipient');

    expect($row)->not->toBeNull()
        ->and($row->property_id)->toBe($property->id)
        ->and($row->actor_type)->toBe(MailActorType::Admin)
        ->and($row->actor_user_id)->toBe($admin->id)
        ->and($row->notification_type)->toBe('PropertyWentLiveNotification')
        ->and($row->recipient)->toBe($owner->email)
        ->and($rawRecipient)->not->toBe($owner->email)
        ->and($row->recipient_hmac)->toBe(MailEvent::recipientHmac($owner->email))
        ->and($row->recipient_hmac)->not->toBe(hash('sha256', strtolower($owner->email)))
        ->and($row->recipient_count)->toBe(1)
        ->and($row->status)->toBe(MailStatus::Sent)
        ->and($row->subject)->toContain($property->name);

    // No internal metadata headers leaked onto the email
    foreach ($sentHeaders as $headerName) {
        expect($headerName)->not->toStartWith('x-estatell-')
            ->and($headerName)->not->toStartWith('x-roommah-')
            ->and($headerName)->not->toContain('property-id')
            ->and($headerName)->not->toContain('user-id');
    }
});

test('invitations, device codes and password resets are logged without leaking codes or tokens', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $role = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::Manager)->firstOrFail();

    // 1. Device code: sign-in code must NOT be in subject, mail log, error, or activity log
    $secretCode = '847291';
    $owner->notifyNow(new NewDeviceCodeNotification($secretCode, 'Chrome', '127.0.0.1', 'Kuala Lumpur'));

    $otpRow = MailEvent::query()->where('notification_type', 'NewDeviceCodeNotification')->first();
    expect($otpRow)->not->toBeNull()
        ->and($otpRow->subject)->not->toContain($secretCode)
        ->and((string) $otpRow->error)->not->toContain($secretCode);

    // Also test SendNewDeviceCode end-to-end
    $code = app(SendNewDeviceCode::class)($owner, request());
    $latestOtpRow = MailEvent::query()->where('notification_type', 'NewDeviceCodeNotification')->latest('id')->first();
    expect($latestOtpRow->subject)->not->toContain($code);

    // 2. Staff invitation: raw token must NOT be in mail log or activity log
    $rawInviteToken = 'secret-invite-token-xyz987';
    $invitation = $property->staffInvitations()->create([
        'email' => 'invitee@example.test',
        'role_id' => $role->id,
        'invited_by' => $owner->id,
        'token_hash' => hash('sha256', $rawInviteToken),
        'expires_at' => now()->addHours(72),
        'last_sent_at' => now(),
    ]);
    Notification::route('mail', 'invitee@example.test')
        ->notifyNow(new StaffInvitationNotification($invitation->load(['property', 'role']), $rawInviteToken));

    $inviteRow = MailEvent::query()->where('notification_type', 'StaffInvitationNotification')->first();
    expect($inviteRow)->not->toBeNull()
        ->and($inviteRow->property_id)->toBe($property->id)
        ->and($inviteRow->subject)->not->toContain($rawInviteToken)
        ->and((string) $inviteRow->error)->not->toContain($rawInviteToken);

    // 3. Password reset: reset token must NOT be in mail log
    $resetToken = 'secret-reset-token-abc123';
    $owner->notifyNow(new ResetPassword($resetToken));

    $resetRow = MailEvent::query()->where('notification_type', 'ResetPassword')->first();
    expect($resetRow)->not->toBeNull()
        ->and($resetRow->subject)->not->toContain($resetToken)
        ->and((string) $resetRow->error)->not->toContain($resetToken);

    // Ensure activity log has none of these secrets
    $activityJson = Activity::query()->get()->toJson();
    expect($activityJson)->not->toContain($secretCode)
        ->and($activityJson)->not->toContain($code)
        ->and($activityJson)->not->toContain($rawInviteToken)
        ->and($activityJson)->not->toContain($resetToken);

    // Also ensure IssueStaffInvitation logs mail without throwing
    app(IssueStaffInvitation::class)($property, $owner, 'another@example.test', $role);
    expect(MailEvent::query()->where('recipient_hmac', MailEvent::recipientHmac('another@example.test'))->exists())->toBeTrue();
});

test('failed sends are logged both inside and outside notifications', function () {
    // Outside a notification via Symfony FailedMessageEvent
    $email = (new Email)
        ->from('noreply@roommah.test')
        ->to('failed@example.test')
        ->subject('Direct Mail Failure');

    Event::dispatch(new FailedMessageEvent($email, new TransportException('MillionSend 503: service_unavailable')));

    $directRow = MailEvent::query()->where('recipient_hmac', MailEvent::recipientHmac('failed@example.test'))->first();
    expect($directRow)->not->toBeNull()
        ->and($directRow->status)->toBe(MailStatus::Failed)
        ->and($directRow->error)->toBe('MillionSend 503: service_unavailable');

    // Non-MillionSend exception is sanitized to class basename so no token can leak
    $email2 = (new Email)
        ->from('noreply@roommah.test')
        ->to('failed2@example.test')
        ->subject('SMTP Failure');

    Event::dispatch(new FailedMessageEvent($email2, new RuntimeException('Failed with secret token=abc123xyz')));

    $sanitizedRow = MailEvent::query()->where('recipient_hmac', MailEvent::recipientHmac('failed2@example.test'))->first();
    expect($sanitizedRow)->not->toBeNull()
        ->and($sanitizedRow->status)->toBe(MailStatus::Failed)
        ->and($sanitizedRow->error)->toBe('RuntimeException')
        ->and($sanitizedRow->error)->not->toContain('abc123xyz');
});

test('a mail log database failure is reported and never fails the mail send', function () {
    $reported = [];
    $originalHandler = app(ExceptionHandler::class);
    app()->instance(ExceptionHandler::class, new class($originalHandler, $reported) implements ExceptionHandler
    {
        /** @param array<int, Throwable> $reported */
        public function __construct(
            private readonly ExceptionHandler $inner,
            public array &$reported,
        ) {}

        public function report(Throwable $e): void
        {
            $this->reported[] = $e;
        }

        public function shouldReport(Throwable $e): bool
        {
            return true;
        }

        public function render($request, Throwable $e)
        {
            return $this->inner->render($request, $e);
        }

        public function renderForConsole($output, Throwable $e): void
        {
            $this->inner->renderForConsole($output, $e);
        }
    });

    MailEvent::creating(function (): void {
        throw new RuntimeException('Mail log table unavailable');
    });

    try {
        Mail::raw('Important message', function ($message): void {
            $message->to('guest@example.test')->subject('Must still send');
        });
    } finally {
        MailEvent::flushEventListeners();
    }

    expect($reported)->toHaveCount(1)
        ->and($reported[0]->getMessage())->toBe('Mail log table unavailable')
        ->and(MailEvent::query()->count())->toBe(0);
});

test('admin mail log enforces admin access, supports filters and hmac search, and rejects bad input', function () {
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);
    $staff = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);
    $admin = User::factory()->admin()->create();

    $eventA = MailEvent::query()->create([
        'property_id' => $propertyA->id,
        'actor_type' => MailActorType::Admin,
        'actor_user_id' => $admin->id,
        'notification_type' => 'PropertyWentLiveNotification',
        'recipient' => 'Alice@Example.Test',
        'recipient_hmac' => MailEvent::recipientHmac('Alice@Example.Test'),
        'recipient_count' => 1,
        'subject' => '100% Confirmed _ Special',
        'status' => MailStatus::Delivered,
        'provider_message_id' => 'msg_a',
        'sent_at' => '2026-07-01 16:00:00',
    ]);

    MailEvent::query()->create([
        'property_id' => $propertyB->id,
        'actor_type' => MailActorType::System,
        'recipient' => 'bob@example.test',
        'recipient_hmac' => MailEvent::recipientHmac('bob@example.test'),
        'recipient_count' => 1,
        'subject' => 'Other Welcome Email',
        'status' => MailStatus::Bounced,
        'provider_message_id' => 'msg_b',
        'sent_at' => '2026-07-02 16:00:00',
    ]);

    // Guests redirect, non-admin staff get 404
    $this->get(route('admin.mail-log.index'))->assertRedirect(route('login'));
    $this->actingAs($staff)->get(route('admin.mail-log.index'))->assertNotFound();
    $this->actingAs($staff)->get(route('admin.mail-log.show', $eventA))->assertNotFound();

    // Admin sees list and detail
    $this->actingAs($admin)
        ->get(route('admin.mail-log.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/mail-log/index')
            ->has('events.data', 2)
            ->where('counts.delivered', 1)
            ->where('counts.bounced', 1)
        );

    $this->actingAs($admin)
        ->get(route('admin.mail-log.show', $eventA))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/mail-log/show')
            ->where('event.id', $eventA->id)
            ->where('event.recipient', 'Alice@Example.Test')
        );

    $this->get(route('admin.mail-log.index', ['type' => 'PropertyWentLiveNotification']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('notificationTypes', ['PropertyWentLiveNotification', null])
            ->where('filters.type', 'PropertyWentLiveNotification')
            ->where('counts.bounced', 0)
            ->has('events.data', 1)
            ->where('events.data.0.actorName', $admin->name)
            ->where('events.data.0.notificationType', 'PropertyWentLiveNotification')
        );

    $this->get(route('admin.mail-log.index', ['type' => 'unspecified']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('events.data', 1)
            ->where('events.data.0.actorTypeLabel', 'System')
            ->where('counts.delivered', 0)
        );

    $this->get(route('admin.mail-log.index', ['type' => '%']))->assertSessionHasErrors('type');

    // Search by full email uses HMAC (case-insensitive)
    $this->actingAs($admin)
        ->get(route('admin.mail-log.index', ['search' => 'alice@example.test']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('events.data', 1)
            ->where('events.data.0.id', $eventA->id)
        );

    // Search by subject uses SearchPattern (literal % and _)
    $this->actingAs($admin)
        ->get(route('admin.mail-log.index', ['search' => '100%']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('events.data', 1)
            ->where('events.data.0.id', $eventA->id)
        );

    // Filter by status, property and date range
    $this->actingAs($admin)
        ->get(route('admin.mail-log.index', [
            'status' => MailStatus::Delivered->value,
            'property' => $propertyA->id,
            'from' => '2026-07-02',
            'to' => '2026-07-02',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('events.data', 1)
            ->where('events.data.0.id', $eventA->id)
        );

    $this->actingAs($admin)
        ->get(route('admin.mail-log.index', ['property' => $propertyA->id, 'status' => 'bounced']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('events.total', 0)
            ->where('counts.bounced', 0)
            ->where('counts.delivered', 1)
        );

    $this->actingAs($admin)
        ->get(route('admin.mail-log.index', ['from' => '2026-07-02', 'to' => '2026-07-02', 'per_page' => 10]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('events.per_page', 10)
            ->where('events.total', 1)
            ->where('events.data.0.id', $eventA->id)
            ->where('counts.delivered', 1)
            ->where('counts.bounced', 0)
        );

    // Bad ID answers 404, never 500
    $this->actingAs($admin)->get('/admin/mail-log/not-a-number')->assertNotFound();
    $this->actingAs($admin)->get('/admin/mail-log/99999999')->assertNotFound();

    // Array filters and bad dates answer 422, never 500
    $this->actingAs($admin)->getJson('/admin/mail-log?search[]=x')->assertJsonValidationErrors('search');
    $this->actingAs($admin)->getJson('/admin/mail-log?status[]=sent')->assertJsonValidationErrors('status');
    $this->actingAs($admin)->getJson('/admin/mail-log?property[]=1')->assertJsonValidationErrors('property');
    $this->actingAs($admin)->getJson('/admin/mail-log?from=not-a-date')->assertJsonValidationErrors('from');
    $this->actingAs($admin)->getJson('/admin/mail-log?to=2026-99-99')->assertJsonValidationErrors('to');
    $this->actingAs($admin)->getJson('/admin/mail-log?from=0000-01-01')->assertJsonValidationErrors('from');
    $this->actingAs($admin)->getJson('/admin/mail-log?to=0000-01-01')->assertJsonValidationErrors('to');
});

test('admin mail log runs a constant number of queries regardless of row count', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $admin = User::factory()->admin()->create();

    for ($i = 0; $i < 15; $i++) {
        MailEvent::query()->create([
            'property_id' => $property->id,
            'actor_type' => MailActorType::Admin,
            'actor_user_id' => $admin->id,
            'recipient' => "user{$i}@example.test",
            'recipient_hmac' => MailEvent::recipientHmac("user{$i}@example.test"),
            'recipient_count' => 1,
            'subject' => "Message {$i}",
            'status' => MailStatus::Sent,
            'sent_at' => now()->subMinutes($i),
        ]);
    }

    $this->actingAs($admin);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get(route('admin.mail-log.index'))->assertOk();
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queryCount)->toBeLessThanOrEqual(10);
});

test('prune mail events command deletes rows older than 90 days and keeps newer ones', function () {
    $this->travelTo(now()->startOfSecond());

    $old = MailEvent::query()->create([
        'actor_type' => MailActorType::System,
        'recipient' => 'old@example.test',
        'recipient_hmac' => MailEvent::recipientHmac('old@example.test'),
        'recipient_count' => 1,
        'subject' => 'Old',
        'status' => MailStatus::Sent,
        'sent_at' => now()->subDays(MailEvent::RETENTION_DAYS + 1),
    ]);

    $recent = MailEvent::query()->create([
        'actor_type' => MailActorType::System,
        'recipient' => 'recent@example.test',
        'recipient_hmac' => MailEvent::recipientHmac('recent@example.test'),
        'recipient_count' => 1,
        'subject' => 'Recent',
        'status' => MailStatus::Sent,
        'sent_at' => now()->subDays(MailEvent::RETENTION_DAYS - 1),
    ]);

    $this->artisan('notifications:prune-mail-events')->assertSuccessful();

    expect(MailEvent::query()->pluck('id')->all())->toBe([$recent->id])
        ->and(MailEvent::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and(app(PruneMailEvents::class)())->toBe(0);
});

test('a notification sent through millionsend is logged with the outcome', function (Closure $answer, MailStatus $status, ?string $providerId, ?string $error) {
    $connection = DB::getDefaultConnection();
    useMillionSend($answer);

    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    try {
        $owner->notifyNow(new PropertyWentLiveNotification($property), ['mail']);
    } catch (TransportException|ConnectionException) {
        expect($status)->toBe(MailStatus::Failed);
    } finally {
        DB::setDefaultConnection($connection);
    }

    $event = MailEvent::query()->sole();

    expect($event->status)->toBe($status)
        ->and($event->provider_message_id)->toBe($providerId)
        ->and($event->error)->toBe($error)
        ->and($event->property_id)->toBe($property->id)
        ->and($event->notification_type)->toBe('PropertyWentLiveNotification');
})->with([
    'accepted' => [fn () => Http::response(['id' => 'msg_1']), MailStatus::Sent, 'msg_1', null],
    'suppressed' => [fn () => Http::response(['name' => 'all_recipients_suppressed'], 422), MailStatus::Suppressed, null, null],
    'refused' => [fn () => Http::response(['name' => 'unavailable'], 503), MailStatus::Failed, null, 'MillionSend 503: unavailable'],
    'unreachable' => [fn () => throw new ConnectionException('Could not connect'), MailStatus::Failed, null, 'ConnectionException'],
]);

test('mail that is not a notification is logged when millionsend refuses it', function () {
    $connection = DB::getDefaultConnection();
    useMillionSend(fn () => Http::response(['name' => 'unavailable'], 503));

    try {
        Mail::raw('Hello', fn ($message) => $message->to('guest@example.test')->subject('Direct'));
        $this->fail('The failed send must reach the caller.');
    } catch (TransportException) {
        // Expected.
    } finally {
        DB::setDefaultConnection($connection);
    }

    expect(MailEvent::query()->sole()->error)->toBe('MillionSend 503: unavailable');
});

/**
 * MillionSend refuses to send inside a transaction, and every test runs in one.
 * An idle connection stands in for the default one until the request is made.
 */
function useMillionSend(Closure $answer): void
{
    config([
        'mail.default' => 'millionsend',
        'services.millionsend.base_url' => 'https://mail.example.test',
        'services.millionsend.api_key' => 'test-key',
    ]);

    $connection = DB::getDefaultConnection();
    Event::listen(MessageSending::class, fn () => DB::setDefaultConnection('sqlite'));
    Http::fake(function () use ($answer, $connection) {
        DB::setDefaultConnection($connection);

        return $answer();
    });
}
