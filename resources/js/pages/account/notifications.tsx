import { Head, Link, router } from '@inertiajs/react';
import { Inbox } from 'lucide-react';
import { useMemo, useState } from 'react';
import { index as inboxRoute } from '@/actions/App/Http/Controllers/Notifications/NotificationInboxController';
import { update } from '@/actions/App/Http/Controllers/Notifications/UserNotificationPreferenceController';
import { EmptyState } from '@/components/app/empty-state';
import { FormSection } from '@/components/app/form-section';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';

type ChannelCell = {
    channel: string;
    supported: boolean;
    mandatory: boolean;
    enabled: boolean;
    disabledByProperty: boolean;
};

type PreferenceRow = {
    type: string;
    label: string;
    description: string;
    group: string;
    icon: string;
    cells: ChannelCell[];
};

type Props = {
    rows: PreferenceRow[];
};

const CHANNEL_LABELS: Record<string, string> = {
    in_app: 'In-app',
    mail: 'Email',
};

export default function AccountNotifications({ rows }: Props) {
    const [pendingKey, setPendingKey] = useState<string | null>(null);

    const grouped = useMemo(() => {
        const map = new Map<string, PreferenceRow[]>();
        for (const row of rows) {
            const list = map.get(row.group) ?? [];
            list.push(row);
            map.set(row.group, list);
        }
        return Array.from(map.entries());
    }, [rows]);

    const channels = rows[0]?.cells.map((c) => c.channel) ?? [];

    function toggleCell(type: string, channel: string, enabled: boolean) {
        const key = `${type}:${channel}`;
        setPendingKey(key);
        router.put(
            update.url({ type, channel }),
            { enabled },
            {
                preserveScroll: true,
                onFinish: () => setPendingKey(null),
            },
        );
    }

    return (
        <div className="mx-auto grid w-full max-w-4xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Notification preferences" />
            <PageHeader
                title="Notification preferences"
                description="Choose how you receive notifications across your active properties."
                actions={
                    <Button asChild size="sm" variant="outline">
                        <Link href={inboxRoute.url()}>
                            <Inbox className="size-4" />
                            Back to inbox
                        </Link>
                    </Button>
                }
            />

            {grouped.length === 0 ? (
                <EmptyState
                    title="No configurable notifications"
                    description="You do not currently have active property memberships with configurable notifications."
                />
            ) : (
                <div className="grid gap-6">
                    {grouped.map(([group, groupRows]) => (
                        <FormSection key={group} title={group}>
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[460px] border-collapse text-sm">
                                    <thead>
                                        <tr className="border-b text-left">
                                            <th className="py-2 pr-4 font-medium">
                                                Notification
                                            </th>
                                            {channels.map((channel) => (
                                                <th
                                                    key={channel}
                                                    className="w-32 px-3 py-2 text-center font-medium"
                                                >
                                                    {CHANNEL_LABELS[channel] ??
                                                        channel}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {groupRows.map((row) => (
                                            <tr
                                                key={row.type}
                                                className="border-b last:border-b-0"
                                            >
                                                <td className="py-3 pr-4">
                                                    <p className="font-medium">
                                                        {row.label}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {row.description}
                                                    </p>
                                                </td>
                                                {row.cells.map((cell) => {
                                                    const key = `${row.type}:${cell.channel}`;
                                                    return (
                                                        <td
                                                            key={cell.channel}
                                                            className="px-3 py-3 text-center"
                                                        >
                                                            {!cell.supported ? (
                                                                <span className="text-muted-foreground">
                                                                    —
                                                                </span>
                                                            ) : cell.mandatory ? (
                                                                <StatusBadge tone="neutral">
                                                                    Required
                                                                </StatusBadge>
                                                            ) : cell.disabledByProperty ? (
                                                                <StatusBadge>
                                                                    Off by
                                                                    property
                                                                </StatusBadge>
                                                            ) : (
                                                                <Switch
                                                                    disabled={
                                                                        pendingKey ===
                                                                        key
                                                                    }
                                                                    checked={
                                                                        cell.enabled
                                                                    }
                                                                    aria-label={`${row.label} (${CHANNEL_LABELS[cell.channel] ?? cell.channel})`}
                                                                    onCheckedChange={(
                                                                        v,
                                                                    ) =>
                                                                        toggleCell(
                                                                            row.type,
                                                                            cell.channel,
                                                                            v,
                                                                        )
                                                                    }
                                                                />
                                                            )}
                                                        </td>
                                                    );
                                                })}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </FormSection>
                    ))}
                </div>
            )}
        </div>
    );
}
