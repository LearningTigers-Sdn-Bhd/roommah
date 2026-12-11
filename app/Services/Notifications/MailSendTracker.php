<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use Symfony\Component\Mime\Email;

/**
 * Keeps per-send metadata (notification class, property ID, pending email) in memory
 * for the duration of a single mail send so internal IDs never touch email headers.
 */
final class MailSendTracker
{
    private ?string $notificationType = null;

    private ?int $propertyId = null;

    private ?Email $pendingEmail = null;

    public function rememberNotification(?string $notificationType, ?int $propertyId): void
    {
        $this->notificationType = $notificationType;
        $this->propertyId = $propertyId;
    }

    public function rememberSending(Email $email, ?string $notificationType): void
    {
        $this->pendingEmail = $email;

        if ($notificationType !== null) {
            $this->notificationType = $notificationType;
        }
    }

    /**
     * @return array{email: Email|null, notification_type: string|null, property_id: int|null}
     */
    public function pull(): array
    {
        $state = [
            'email' => $this->pendingEmail,
            'notification_type' => $this->notificationType,
            'property_id' => $this->propertyId,
        ];

        $this->reset();

        return $state;
    }

    public function hasPendingEmail(): bool
    {
        return $this->pendingEmail !== null;
    }

    public function reset(): void
    {
        $this->notificationType = null;
        $this->propertyId = null;
        $this->pendingEmail = null;
    }
}
