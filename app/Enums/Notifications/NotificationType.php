<?php

declare(strict_types=1);

namespace App\Enums\Notifications;

use App\Enums\Staff\PermissionEnum;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum NotificationType: string
{
    case StaffJoined = 'staff_joined';
    case PropertyWentLive = 'property_went_live';

    /**
     * @return list<NotificationChannel>
     */
    public function channels(): array
    {
        return match ($this) {
            self::StaffJoined,
            self::PropertyWentLive => [NotificationChannel::Database, NotificationChannel::Mail],
        };
    }

    public function supportsChannel(NotificationChannel $channel): bool
    {
        return in_array($channel, $this->channels(), true);
    }

    public function defaultEnabled(NotificationChannel $channel): bool
    {
        return $this->supportsChannel($channel);
    }

    public function canOptOut(NotificationChannel $channel): bool
    {
        if (! $this->supportsChannel($channel)) {
            return false;
        }

        return match ($this) {
            self::StaffJoined => true,
            self::PropertyWentLive => false,
        };
    }

    public function recipientPermission(): ?PermissionEnum
    {
        return match ($this) {
            self::StaffJoined => PermissionEnum::StaffManage,
            self::PropertyWentLive => null,
        };
    }

    public function ownersOnly(): bool
    {
        return match ($this) {
            self::PropertyWentLive => true,
            self::StaffJoined => false,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::StaffJoined => __('Staff member joined'),
            self::PropertyWentLive => __('Property went live'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::StaffJoined => __('Sent to staff who can manage staff when someone accepts an invitation.'),
            self::PropertyWentLive => __('Sent to property Owners when the property goes live.'),
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::StaffJoined,
            self::PropertyWentLive => __('Account and setup'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::StaffJoined => 'user-plus',
            self::PropertyWentLive => 'check-circle',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::StaffJoined,
            self::PropertyWentLive => 'neutral',
        };
    }
}
