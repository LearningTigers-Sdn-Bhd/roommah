<?php

declare(strict_types=1);

namespace App\Notifications\Staff;

use App\Models\Staff\StaffInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued and encrypted because it carries the raw invitation token.
 */
final class StaffInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly StaffInvitation $invitation,
        public readonly string $token,
        private readonly ?string $recipientName = null,
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $propertyName = $this->invitation->property->name;
        $roleName = $this->invitation->role->name;
        $url = route('invitations.show', ['token' => $this->token]);

        $message = new MailMessage;
        if (isset($this->recipientName)) {
            $message->greeting(__('Hello :name,', ['name' => $this->recipientName]));
        }

        return $message
            ->subject(__('You are invited to join :property', ['property' => $propertyName]))
            ->line(__('You have been invited to join :property as :role.', [
                'property' => $propertyName,
                'role' => $roleName,
            ]))
            ->action(__('Accept invitation'), $url)
            ->line(__('This link expires in :hours hours and can only be used once.', [
                'hours' => StaffInvitation::VALID_HOURS,
            ]));
    }
}
