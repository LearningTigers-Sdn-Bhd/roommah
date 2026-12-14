<?php

declare(strict_types=1);

namespace App\Notifications\Platform;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class PartnerInvitationNotice extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(public readonly string $partnerName, public readonly string $token)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject(__('Roommah partner invitation'))
            ->line(__('You are invited to manage properties for :name.', ['name' => $this->partnerName]))
            ->action(__('Accept invitation'), route('partner-invitations.show', ['token' => $this->token]))
            ->line(__('This one-time link expires in seven days.'));
    }
}
