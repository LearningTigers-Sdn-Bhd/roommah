<?php

declare(strict_types=1);

namespace App\Notifications\Notifications;

use App\Enums\Notifications\NotificationType;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

final class StaffJoinedNotification extends PropertyNotification
{
    public readonly string $propertyName;

    public readonly string $joinedUserName;

    public readonly string $roleName;

    public readonly string $path;

    public function __construct(Property $property, User $joinedUser, Role $role)
    {
        parent::__construct(NotificationType::StaffJoined, $property->id);

        $this->propertyName = $property->name;
        $this->joinedUserName = $joinedUser->name;
        $this->roleName = $role->name;
        $this->path = route('property.settings.staff.index', ['property' => $property->code], absolute: false);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__(':name joined :property', [
                'name' => $this->joinedUserName,
                'property' => $this->propertyName,
            ]))
            ->line(__(':name accepted their invitation to join :property as :role.', [
                'name' => $this->joinedUserName,
                'property' => $this->propertyName,
                'role' => $this->roleName,
            ]))
            ->action(__('View staff'), url($this->path));
    }

    /**
     * @return array<string, string>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => __(':name joined :property', [
                'name' => $this->joinedUserName,
                'property' => $this->propertyName,
            ]),
            'body' => __('Joined as :role.', [
                'role' => $this->roleName,
            ]),
            'url' => $this->path,
        ];
    }
}
