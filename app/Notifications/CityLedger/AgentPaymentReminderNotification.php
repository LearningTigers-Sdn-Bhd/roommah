<?php

declare(strict_types=1);

namespace App\Notifications\CityLedger;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued email to a company paying per booking: the schedule, a reminder before a stage is due, or an overdue
 * notice. It never contains a password or another company's figures.
 */
final class AgentPaymentReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /**
     * @param  list<array{label: string, amount: string, due: string}>  $stages
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $propertyName,
        public readonly string $propertyCode,
        public readonly int $reservationId,
        public readonly string $reference,
        public readonly string $arrival,
        public readonly array $stages,
        public readonly string $amountDue,
        public readonly string $dueText,
        public readonly string $currency,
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
        $subject = match ($this->kind) {
            'schedule' => __('Payment schedule for booking :reference', ['reference' => $this->reference]),
            'reminder' => __('Payment due soon for booking :reference', ['reference' => $this->reference]),
            default => __('Payment overdue for booking :reference', ['reference' => $this->reference]),
        };

        $message = (new MailMessage)
            ->subject($subject)
            ->line(__(':property · booking :reference arriving :arrival', [
                'property' => $this->propertyName,
                'reference' => $this->reference,
                'arrival' => $this->arrival,
            ]));

        if ($this->kind === 'overdue') {
            $message->line(__('A payment is not paid yet. Pay now or send a payment slip in the portal.'));
        } elseif ($this->kind === 'reminder') {
            $message->line(__('Please pay :currency :amount by :due.', [
                'currency' => $this->currency,
                'amount' => $this->amountDue,
                'due' => $this->dueText,
            ]));
        }

        foreach ($this->stages as $stage) {
            $message->line(__(':label: :currency :amount by :due', [
                'label' => $stage['label'],
                'currency' => $this->currency,
                'amount' => $stage['amount'],
                'due' => $stage['due'],
            ]));
        }

        return $message->action(__('Open the booking'), route('portal.dashboard'));
    }
}
