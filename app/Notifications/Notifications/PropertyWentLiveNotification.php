<?php

declare(strict_types=1);

namespace App\Notifications\Notifications;

use App\Enums\Notifications\NotificationType;
use App\Models\Property\Property;
use Illuminate\Notifications\Messages\MailMessage;

final class PropertyWentLiveNotification extends PropertyNotification
{
    public readonly string $propertyName;

    public readonly string $path;

    public function __construct(Property $property)
    {
        parent::__construct(NotificationType::PropertyWentLive, $property->id);

        $this->propertyName = $property->name;
        $this->path = route('property.dashboard', ['property' => $property->code], absolute: false);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__(':property is now live', [
                'property' => $this->propertyName,
            ]))
            ->line(__(':property is now live and ready for daily operations.', [
                'property' => $this->propertyName,
            ]))
            ->action(__('Open property'), url($this->path));
    }

    /**
     * @return array<string, string>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => __(':property is now live', [
                'property' => $this->propertyName,
            ]),
            'body' => __('Your property is now live and ready for daily operations.'),
            'url' => $this->path,
        ];
    }
}
