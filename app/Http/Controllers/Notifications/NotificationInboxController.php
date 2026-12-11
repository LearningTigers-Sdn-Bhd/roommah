<?php

declare(strict_types=1);

namespace App\Http\Controllers\Notifications;

use App\Actions\Notifications\MarkAllNotificationsRead;
use App\Actions\Notifications\MarkNotificationRead;
use App\Actions\Notifications\MarkNotificationUnread;
use App\Data\Notifications\NotificationItemData;
use App\Enums\Notifications\NotificationInboxTab;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\NotificationInboxIndexRequest;
use App\Models\Notifications\PropertyDatabaseNotification;
use App\Models\User;
use App\Services\Notifications\NotificationInbox;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class NotificationInboxController extends Controller
{
    private const int PER_PAGE = 20;

    public function index(NotificationInboxIndexRequest $request, NotificationInbox $inbox): Response
    {
        /** @var User $user */
        $user = $request->user();
        $tab = $request->tab();

        $notifications = $inbox->tab($user, $tab)
            ->with('property:id,code,name')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(static fn (PropertyDatabaseNotification $row): NotificationItemData => NotificationItemData::fromNotification($row));

        $unreadCount = $tab === NotificationInboxTab::Unread
            ? $notifications->total()
            : $inbox->unreadCount($user);

        return Inertia::render('account/inbox', [
            'notifications' => $notifications,
            'tab' => $tab->value,
            'unreadCount' => $unreadCount,
        ]);
    }

    public function markRead(
        Request $request,
        string $notification,
        NotificationInbox $inbox,
        MarkNotificationRead $markRead,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $row = $inbox->find($user, $notification);

        if ($row === null) {
            abort(404);
        }

        $markRead($row);

        return back();
    }

    public function markUnread(
        Request $request,
        string $notification,
        NotificationInbox $inbox,
        MarkNotificationUnread $markUnread,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $row = $inbox->find($user, $notification);

        if ($row === null) {
            abort(404);
        }

        $markUnread($row);

        return back();
    }

    public function markAllRead(Request $request, MarkAllNotificationsRead $markAllRead): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $markAllRead($user);

        return back();
    }
}
