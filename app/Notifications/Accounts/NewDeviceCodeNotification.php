<?php

declare(strict_types=1);

namespace App\Notifications\Accounts;

use App\Models\User;
use App\Services\Accounts\NewDeviceCodes;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent synchronously (not queued) because the user is waiting on the verification page.
 */
final class NewDeviceCodeNotification extends Notification
{
    public function __construct(
        public readonly string $code,
        public readonly ?string $device,
        public readonly ?string $ipAddress,
        public readonly ?string $place,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__(':code is your :app sign-in code', ['code' => $this->code, 'app' => (string) config('app.name')]))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('Someone signed in to your account on a new device or browser. Enter this code to finish signing in.'))
            ->line($this->code);

        if ($this->device !== null) {
            $mail->line(__('Device: :device', ['device' => $this->device]));
        }

        if ($this->ipAddress !== null) {
            $mail->line(__('IP address: :ip', ['ip' => $this->ipAddress]));
        }

        if ($this->place !== null) {
            $mail->line(__('Location: :place', ['place' => $this->place]));
        }

        return $mail
            ->line(__('The code expires in :minutes minutes.', ['minutes' => NewDeviceCodes::VALID_MINUTES]))
            ->line(__('If this was not you, do not share the code and change your password.'));
    }
}
