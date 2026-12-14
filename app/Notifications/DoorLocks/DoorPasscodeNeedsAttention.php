<?php

declare(strict_types=1);

namespace App\Notifications\DoorLocks;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class DoorPasscodeNeedsAttention extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $propertyId, public readonly int $passcodeId, public readonly bool $removal)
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
        return (new MailMessage)
            ->subject($this->removal ? __('Door PIN removal failed') : __('Door PIN could not be issued'))
            ->line(__('Open Door locks for property :property and review credential :credential.', ['property' => $this->propertyId, 'credential' => $this->passcodeId]))
            ->line($this->removal ? __('The PIN may still open the previous room. Secure the room and retry removal.') : __('Arrange guest access and retry after fixing the lock connection.'));
    }
}
