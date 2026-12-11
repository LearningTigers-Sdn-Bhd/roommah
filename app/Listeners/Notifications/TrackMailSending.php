<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Services\Notifications\MailSendTracker;
use Illuminate\Mail\Events\MessageSending;

final class TrackMailSending
{
    public function __construct(
        private readonly MailSendTracker $tracker,
    ) {}

    public function handle(MessageSending $event): void
    {
        $notification = $event->data['__laravel_notification'] ?? null;

        $this->tracker->rememberSending(
            $event->message,
            is_string($notification) ? $notification : null,
        );
    }
}
