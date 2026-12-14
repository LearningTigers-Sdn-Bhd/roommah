<?php

declare(strict_types=1);

namespace App\Notifications\Portal;

use App\Models\Companies\CompanyUser;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Invites a company login to a property's company. Queued and encrypted because it carries the raw token.
 */
final class CompanyLinkInvitation extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly string $token,
        public readonly string $propertyName,
        public readonly string $companyName,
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
        return (new MailMessage)
            ->subject(__('You are invited to book with :property', ['property' => $this->propertyName]))
            ->line(__(':property added :company to your company portal account.', [
                'property' => $this->propertyName,
                'company' => $this->companyName,
            ]))
            ->action(__('Review the invitation'), route('portal.invitations.show', ['token' => $this->token]))
            ->line(__('This link expires in :hours hours and can only be used once.', ['hours' => CompanyUser::INVITATION_HOURS]));
    }
}
