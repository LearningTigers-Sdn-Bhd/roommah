<?php

declare(strict_types=1);

namespace App\Notifications\Onboarding;

use App\Enums\Notifications\NotificationType;
use App\Enums\Onboarding\Step;
use App\Enums\Property\PropertyStatus;
use App\Models\Property\Property;
use App\Notifications\Notifications\PropertyNotification;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;

final class OnboardingReminder extends PropertyNotification
{
    public readonly string $propertyName;

    public readonly string $path;

    private readonly ?CarbonImmutable $lastActivity;

    public function __construct(Property $property, public readonly Step $nextStep, private readonly int $stage)
    {
        parent::__construct(NotificationType::OnboardingReminder, $property->id);

        $this->lastActivity = $property->onboarding_last_activity_at;
        $this->propertyName = $property->name;
        $this->path = route('property.onboarding.show', ['property' => $property, 'step' => $nextStep], absolute: false);
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return Property::query()->whereKey($this->propertyId)
            ->where('status', PropertyStatus::Onboarding)
            ->where('onboarding_reminder_stage', $this->stage)
            ->where('onboarding_last_activity_at', $this->lastActivity)
            ->exists()
            && parent::shouldSend($notifiable, $channel);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $content = $this->toDatabase($notifiable);

        return (new MailMessage)->subject($content['title'])->line($content['body'])
            ->action(__('Continue setup'), url($this->path));
    }

    /** @return array{title: string, body: string, url: string} */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => __('Continue setup for :property', ['property' => $this->propertyName]),
            'body' => __('Your next step is :step.', ['step' => $this->nextStep->label()]),
            'url' => $this->path,
        ];
    }
}
