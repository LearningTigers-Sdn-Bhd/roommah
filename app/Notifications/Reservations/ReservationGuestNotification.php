<?php

declare(strict_types=1);

namespace App\Notifications\Reservations;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Property-scoped guest email notification for confirmation letters and booking summaries.
 */
final class ReservationGuestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $emailSubject,
        public readonly string $emailBody,
        public readonly ?string $replyToEmail = null,
        public readonly ?string $attachmentName = null,
        public readonly ?string $attachmentPdfBase64 = null,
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
        $mail = (new MailMessage)->subject($this->emailSubject);

        if ($this->replyToEmail !== null && $this->replyToEmail !== '') {
            $mail->replyTo($this->replyToEmail);
        }

        foreach (preg_split('/\R{2,}/', trim($this->emailBody)) ?: [] as $paragraph) {
            $trimmed = trim($paragraph);

            if ($trimmed !== '') {
                $mail->line($trimmed);
            }
        }

        if ($this->attachmentName !== null && $this->attachmentPdfBase64 !== null) {
            $decoded = base64_decode($this->attachmentPdfBase64, true);

            if ($decoded !== false) {
                $mail->attachData($decoded, $this->attachmentName, ['mime' => 'application/pdf']);
            }
        }

        return $mail;
    }
}
