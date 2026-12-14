<?php

declare(strict_types=1);

namespace App\Notifications\SelfCheckIn;

use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Services\SelfCheckIn\StayAccess;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\ConfigurationUrlParser;
use SensitiveParameter;

final class StayLinkNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly int $propertyId,
        private readonly int $grantId,
        private readonly string $mailer,
        #[SensitiveParameter] private readonly string $token,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        if (! $notifiable instanceof AnonymousNotifiable || self::deliveryMailer() !== $this->mailer) {
            return false;
        }

        $property = Property::query()->find($this->propertyId);
        $access = app(StayAccess::class);
        $stay = $property === null ? null : $access->pendingLink($property, $this->grantId);
        $reservation = $stay?->reservation()->where('property_id', $this->propertyId)->first();
        $email = $reservation instanceof Reservation ? $access->bookerEmail($reservation) : null;

        return $email !== null && $email === $notifiable->routeNotificationFor('mail');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $property = Property::query()->findOrFail($this->propertyId);
        $url = rtrim((string) config('app.url'), '/').route('self-check-in.entry', $property, absolute: false).'#stay='.$this->token;

        return (new MailMessage)
            ->mailer($this->mailer)
            ->subject(__('Self check-in for your stay at :property', ['property' => $property->name]))
            ->line(__('Open your stay using this private link. It can be used only once.'))
            ->action(__('Open your stay'), $url);
    }

    public static function deliveryMailer(): ?string
    {
        $mailer = config('mail.default');
        if (! is_string($mailer) || config('mail.driver') || config('mail.to')) {
            return null;
        }

        $settings = config('mail.mailers.'.$mailer);
        if (! is_array($settings) || isset($settings['to'])) {
            return null;
        }

        $transport = isset($settings['url'])
            ? (new ConfigurationUrlParser)->parseConfiguration($settings)['driver'] ?? null
            : $settings['transport'] ?? null;

        // Composite transports can fall back to logging a complete message. Use concrete delivery only.
        return in_array($transport, ['smtp', 'sendmail', 'ses', 'postmark', 'resend', 'millionsend'], true)
            || ($transport === 'array' && app()->runningUnitTests()) ? $mailer : null;
    }
}
