<?php

declare(strict_types=1);

namespace App\Notifications\Owners;

use App\Models\Owners\UnitOwnerUser;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Invites an owner to set a password, or to accept access to a property. Queued and encrypted because it carries the
 * raw invitation token. An existing owner login gets no token: it signs in and accepts in the portal.
 */
final class UnitOwnerInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly UnitOwnerUser $link,
        public readonly ?string $token,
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
        $link = $this->link->loadMissing('property');
        $property = $link->property->name;

        if ($this->token === null) {
            return (new MailMessage)
                ->subject(__('Access to :property is waiting for you', ['property' => $property]))
                ->line(__(':property would like to share your unit statements with you.', ['property' => $property]))
                ->action(__('Review the invitation'), route('owner.index'))
                ->line(__('Nothing is shared until you accept.'));
        }

        return (new MailMessage)
            ->subject(__('You are invited to the :property owner portal', ['property' => $property]))
            ->line(__('Choose your own password to open your owner account for :property.', ['property' => $property]))
            ->action(__('Set your password'), route('owner.invitations.show', ['token' => $this->token]))
            ->line(__('This link expires in :hours hours and can only be used once.', ['hours' => $link::VALID_HOURS]));
    }
}
