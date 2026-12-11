<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\Notifications\NotificationInboxTab;
use App\Models\Notifications\PropertyDatabaseNotification;
use App\Models\Staff\PropertyMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final class NotificationInbox
{
    /**
     * Notifications the user may still see: their own rows from properties
     * where they still hold an active membership.
     *
     * @return Builder<PropertyDatabaseNotification>
     */
    public function visible(User $user): Builder
    {
        return PropertyDatabaseNotification::query()
            ->whereMorphedTo('notifiable', $user)
            ->whereIn(
                'property_id',
                PropertyMembership::query()
                    ->select('property_id')
                    ->where('user_id', $user->id)
                    ->active(),
            )
            ->latest('created_at');
    }

    /**
     * @return Builder<PropertyDatabaseNotification>
     */
    public function tab(User $user, NotificationInboxTab $tab): Builder
    {
        $query = $this->visible($user);

        return match ($tab) {
            NotificationInboxTab::All => $query,
            NotificationInboxTab::Unread => $query->whereNull('read_at'),
        };
    }

    public function find(User $user, string $id): ?PropertyDatabaseNotification
    {
        if (! Str::isUuid($id)) {
            return null;
        }

        return $this->visible($user)->whereKey($id)->first();
    }

    /**
     * Unread count across all properties the user may still open, in a single query.
     */
    public function unreadCount(User $user): int
    {
        return $this->tab($user, NotificationInboxTab::Unread)->reorder()->count();
    }
}
