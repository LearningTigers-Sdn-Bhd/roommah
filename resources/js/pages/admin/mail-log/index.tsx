import { Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import {
    Ban,
    ChevronRight,
    CircleAlert,
    Mail,
    MailCheck,
    MailWarning,
    Send,
    Tag,
    Undo2,
} from 'lucide-react';
import { DateText } from '@/components/app/date-text';
import { LogDirectory, type LogProps } from '@/features/admin/log-directory';
import { MailStatus } from '@/features/admin/mail-status';
import { typeLabel } from '@/features/admin/mail-type';
import { SystemPage } from '@/features/admin/system-page';
import { index, show } from '@/routes/admin/mail-log';

type Event = App.Data.Notifications.AdminMailEventData;
type Props = LogProps<Event> & {
    notificationTypes: (string | null)[];
    statuses: { value: Event['status']; label: string }[];
};

const icons = {
    sent: Send,
    delivered: MailCheck,
    bounced: Undo2,
    complained: MailWarning,
    failed: CircleAlert,
    suppressed: Ban,
};

const columns: ColumnDef<Event>[] = [
    {
        accessorKey: 'recipient',
        header: 'Recipient',
        cell: ({ row: { original: event } }) => (
            <Link
                href={show(event.id)}
                className="group flex items-center gap-2.5 rounded-md font-medium whitespace-normal outline-offset-4 after:absolute after:inset-0 @3xl:w-[clamp(10rem,21cqi,24rem)]"
            >
                <span className="grid size-8 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary group-hover:bg-primary/15">
                    <Mail aria-hidden className="size-4" />
                </span>
                <span className="wrap-anywhere group-hover:text-primary group-hover:underline">
                    {event.recipient}
                </span>
                <span className="sr-only">{event.subject || 'No subject'}</span>
                <ChevronRight
                    aria-hidden
                    className="ml-auto size-4 shrink-0 text-muted-foreground @3xl:hidden"
                />
            </Link>
        ),
    },
    {
        accessorKey: 'subject',
        header: 'Subject',
        cell: ({ row: { original: event } }) => (
            <div className="wrap-anywhere whitespace-normal @3xl:min-w-40">
                <p className="@3xl:line-clamp-2">
                    {event.subject || 'No subject'}
                </p>
                <p className="mt-0.5 flex items-center gap-1 text-xs text-muted-foreground">
                    <Tag aria-hidden className="size-3 shrink-0" />
                    <span className="sr-only">Type</span>
                    {typeLabel(event.notificationType)}
                </p>
            </div>
        ),
    },
    {
        accessorKey: 'propertyName',
        header: 'Triggered by',
        cell: ({ row: { original: event } }) => (
            <div className="wrap-anywhere whitespace-normal @3xl:min-w-28">
                <p>{event.propertyName ?? 'Platform'}</p>
                <p className="text-xs text-muted-foreground">
                    {event.actorName && `${event.actorName} · `}
                    {event.actorTypeLabel}
                </p>
            </div>
        ),
    },
    {
        accessorKey: 'status',
        header: 'Delivery',
        cell: ({ row }) => <MailStatus event={row.original} />,
    },
    {
        accessorKey: 'sentAt',
        header: 'Sent (MYT)',
        cell: ({ row }) => (
            <div className="flex items-center justify-between gap-3 text-muted-foreground tabular-nums @max-3xl:text-xs">
                <DateText value={row.original.sentAt} />
                <ChevronRight
                    aria-hidden
                    className="hidden size-4 @3xl:block"
                />
            </div>
        ),
    },
];

export default function MailLog({
    statuses,
    notificationTypes,
    ...log
}: Props) {
    return (
        <SystemPage
            title="Mail log"
            description="Sent means the email has left Roommah. Delivered means the receiving mail server confirmed it."
        >
            <LogDirectory
                {...log}
                label="Mail log"
                columns={columns}
                types={notificationTypes.map((type) => ({
                    value: type ?? 'unspecified',
                    label: typeLabel(type),
                }))}
                route={index}
                tabs={statuses.map((status) => ({
                    ...status,
                    icon: icons[status.value],
                }))}
                statusKey="status"
                searchLabel="Search by exact email or subject"
                noun={['message', 'messages']}
                icon={Mail}
                emptyTitle="No outgoing mail yet"
                emptyDescription="Messages will appear here when Roommah sends email."
            />
        </SystemPage>
    );
}
