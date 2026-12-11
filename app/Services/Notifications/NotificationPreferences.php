<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Data\Notifications\NotificationChannelCellData;
use App\Data\Notifications\NotificationPreferenceRowData;
use App\Enums\Notifications\NotificationChannel;
use App\Enums\Notifications\NotificationType;
use App\Models\Notifications\PropertyNotificationSetting;
use App\Models\Notifications\UserNotificationPreference;
use App\Models\Property\Property;
use App\Models\Staff\PropertyMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

final class NotificationPreferences
{
    public function __construct(
        private readonly NotificationRecipients $recipients,
    ) {}

    /**
     * Delivery channels enabled for the user at the given property.
     *
     * @return list<string>
     */
    public function channelsFor(User $user, NotificationType $type, ?Property $property = null): array
    {
        if ($property === null || ! $this->recipients->canReceive($user, $property, $type)) {
            return [];
        }

        $channels = [];

        foreach ($type->channels() as $channel) {
            if ($this->isChannelEnabled($user, $property, $type, $channel)) {
                $channels[] = $channel->value;
            }
        }

        return $channels;
    }

    public function propertyEnabled(Property $property, NotificationType $type, NotificationChannel $channel): bool
    {
        if (! $type->supportsChannel($channel)) {
            return false;
        }

        if (! $type->canOptOut($channel)) {
            return true;
        }

        $property->loadMissing('notificationSettings');

        $setting = $property->notificationSettings->first(
            static fn (PropertyNotificationSetting $row): bool => $row->type === $type && $row->channel === $channel,
        );

        return $setting !== null ? $setting->enabled : $type->defaultEnabled($channel);
    }

    /**
     * Resolution order: mandatory, then property switch, then user choice.
     */
    public function isChannelEnabled(
        User $user,
        Property $property,
        NotificationType $type,
        NotificationChannel $channel,
    ): bool {
        if (! $type->supportsChannel($channel)) {
            return false;
        }

        if (! $type->canOptOut($channel)) {
            return true;
        }

        if (! $this->propertyEnabled($property, $type, $channel)) {
            return false;
        }

        $user->loadMissing('notificationPreferences');

        $preference = $user->notificationPreferences->first(
            static fn (UserNotificationPreference $row): bool => $row->type === $type && $row->channel === $channel,
        );

        return $preference !== null ? $preference->enabled : $type->defaultEnabled($channel);
    }

    /**
     * First active property where the user can receive this type and the property has this channel on.
     */
    public function enablingProperty(User $user, NotificationType $type, NotificationChannel $channel): ?Property
    {
        $receivable = $this->recipients->receivableTypes($user);

        foreach ($this->activePropertiesFor($user) as $property) {
            if (in_array($type, $receivable[$property->id] ?? [], true)
                && $this->propertyEnabled($property, $type, $channel)) {
                return $property;
            }
        }

        return null;
    }

    /**
     * @return list<NotificationPreferenceRowData>
     */
    public function propertyMatrix(Property $property): array
    {
        $property->loadMissing('notificationSettings');

        $rows = [];

        foreach (NotificationType::cases() as $type) {
            $cells = [];

            foreach (NotificationChannel::cases() as $channel) {
                $supported = $type->supportsChannel($channel);
                $mandatory = $supported && ! $type->canOptOut($channel);
                $enabled = $supported && $this->propertyEnabled($property, $type, $channel);

                $cells[] = new NotificationChannelCellData(
                    channel: $channel,
                    supported: $supported,
                    mandatory: $mandatory,
                    enabled: $enabled,
                    disabledByProperty: false,
                );
            }

            $rows[] = new NotificationPreferenceRowData(
                type: $type,
                label: $type->label(),
                description: $type->description(),
                group: $type->group(),
                icon: $type->icon(),
                cells: $cells,
            );
        }

        return $rows;
    }

    /**
     * Only types the user can receive at one or more of their active properties.
     *
     * @return list<NotificationPreferenceRowData>
     */
    public function userMatrix(User $user): array
    {
        $properties = $this->activePropertiesFor($user);

        if ($properties->isEmpty()) {
            return [];
        }

        $user->loadMissing('notificationPreferences');
        $receivable = $this->recipients->receivableTypes($user);
        $rows = [];

        foreach (NotificationType::cases() as $type) {
            $eligibleProperties = $properties->filter(
                static fn (Property $property): bool => in_array($type, $receivable[$property->id] ?? [], true),
            );

            if ($eligibleProperties->isEmpty()) {
                continue;
            }

            $cells = [];

            foreach (NotificationChannel::cases() as $channel) {
                $supported = $type->supportsChannel($channel);
                $mandatory = $supported && ! $type->canOptOut($channel);
                $enabledAtAnyProperty = $supported && $eligibleProperties->contains(
                    fn (Property $property): bool => $this->propertyEnabled($property, $type, $channel),
                );
                $disabledByProperty = $supported && ! $mandatory && ! $enabledAtAnyProperty;

                $preference = $user->notificationPreferences->first(
                    static fn (UserNotificationPreference $row): bool => $row->type === $type && $row->channel === $channel,
                );

                $enabled = match (true) {
                    ! $supported || $disabledByProperty => false,
                    $mandatory => true,
                    default => $preference !== null ? $preference->enabled : $type->defaultEnabled($channel),
                };

                $cells[] = new NotificationChannelCellData(
                    channel: $channel,
                    supported: $supported,
                    mandatory: $mandatory,
                    enabled: $enabled,
                    disabledByProperty: $disabledByProperty,
                );
            }

            $rows[] = new NotificationPreferenceRowData(
                type: $type,
                label: $type->label(),
                description: $type->description(),
                group: $type->group(),
                icon: $type->icon(),
                cells: $cells,
            );
        }

        return $rows;
    }

    /**
     * @return Collection<int, Property>
     */
    private function activePropertiesFor(User $user): Collection
    {
        $memberships = PropertyMembership::query()
            ->where('user_id', $user->id)
            ->active()
            ->with('property.notificationSettings')
            ->orderBy('property_id')
            ->get();

        /** @var Collection<int, Property> $properties */
        $properties = new Collection(
            $memberships->map(static fn (PropertyMembership $membership): Property => $membership->property)->all(),
        );

        return $properties;
    }
}
