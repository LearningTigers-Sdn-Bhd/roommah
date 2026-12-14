<?php

declare(strict_types=1);

namespace App\Notifications\Onboarding;

use App\Enums\Notifications\NotificationType;
use App\Models\Property\Property;
use App\Models\User;
use App\Notifications\Notifications\PropertyNotification;
use Illuminate\Notifications\Messages\MailMessage;

final class SupportAccessStarted extends PropertyNotification
{
    private readonly string $path;

    private readonly string $actorName;

    public function __construct(Property $property, User $actor)
    {
        parent::__construct(NotificationType::SupportAccessStarted, $property->id);
        $this->path = route('property.settings.general', $property, absolute: false);
        $this->actorName = $actor->name;
    }

    /** @return array{title: string, body: string, url: string} */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => __('Support access started'),
            'body' => __(':name started a read-only support session at your property.', ['name' => $this->actorName]),
            'url' => $this->path,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toDatabase($notifiable);

        return (new MailMessage)->subject($data['title'])->line($data['body'])->action(__('Open property settings'), url($data['url']));
    }
}
