<?php

declare(strict_types=1);

namespace App\Http\Controllers\Notifications;

use App\Data\Notifications\AdminMailEventData;
use App\Enums\Notifications\MailStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\AdminMailLogIndexRequest;
use App\Models\Notifications\MailEvent;
use App\Services\Notifications\MailLogDirectory;
use Inertia\Inertia;
use Inertia\Response;

final class AdminMailLogController extends Controller
{
    public function index(AdminMailLogIndexRequest $request, MailLogDirectory $directory): Response
    {
        $search = $request->search();
        $status = $request->status();
        $propertyId = $request->propertyId();
        $from = $request->fromDate();
        $to = $request->toDate();
        $type = $request->notificationType();

        $log = $directory->paginate(
            perPage: $request->perPage(),
            search: $search,
            status: $status,
            propertyId: $propertyId,
            from: $from,
            to: $to,
            type: $type,
        );

        return Inertia::render('admin/mail-log/index', [
            'events' => $log['events']->through(static fn (MailEvent $event): AdminMailEventData => AdminMailEventData::fromMailEvent($event)),
            'counts' => $log['counts'],
            'filters' => [
                'search' => $search,
                'status' => $status?->value,
                'property' => $propertyId,
                'from' => $from,
                'to' => $to,
                'type' => $type,
            ],
            'statuses' => array_map(
                static fn (MailStatus $item): array => ['value' => $item->value, 'label' => $item->label()],
                MailStatus::cases(),
            ),
            'notificationTypes' => fn (): array => $directory->notificationTypes(),
            'properties' => fn (): array => $directory->propertyOptions(),
        ]);
    }

    public function show(MailEvent $mailEvent): Response
    {
        $mailEvent->load(['property:id,code,name', 'actor:id,name']);

        return Inertia::render('admin/mail-log/show', [
            'event' => AdminMailEventData::fromMailEvent($mailEvent),
        ]);
    }
}
