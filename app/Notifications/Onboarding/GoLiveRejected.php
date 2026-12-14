<?php

declare(strict_types=1);

namespace App\Notifications\Onboarding;

use App\Enums\Notifications\NotificationType;
use App\Models\Property\Property;
use App\Notifications\Notifications\PropertyNotification;
use Illuminate\Notifications\Messages\MailMessage;

final class GoLiveRejected extends PropertyNotification
{
    private readonly string $name;

    private readonly string $path;

    public function __construct(Property $property)
    {
        parent::__construct(NotificationType::GoLiveRejected, $property->id);
        $this->name = $property->name;
        $this->path = route('property.onboarding.show', ['property' => $property, 'step' => 'review'], absolute: false);
    }

    /** @return array{title: string, body: string, url: string} */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => __('Property setup needs changes'),
            'body' => __('Open the setup checklist for :name to see the requested changes.', ['name' => $this->name]),
            'url' => $this->path,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toDatabase($notifiable);

        return (new MailMessage)->subject($data['title'])->line($data['body'])->action(__('Open review'), url($data['url']));
    }
}
