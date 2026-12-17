import type { ColumnDef } from '@tanstack/react-table';
import {
    CircleCheck,
    History,
    KeyRound,
    LockKeyhole,
    ShieldX,
    UserRound,
    Globe,
    Smartphone,
    Monitor,
} from 'lucide-react';
import { DateText } from '@/components/app/date-text';
import { StatusBadge } from '@/components/app/status-badge';
import { LogDirectory, type LogProps } from '@/features/admin/log-directory';
import { SystemPage } from '@/features/admin/system-page';
import { useInitials } from '@/hooks/use-initials';
import { index } from '@/routes/admin/sign-in-log';

type Result = App.Enums.Accounts.SignInResult;
type Tone = 'neutral' | 'success' | 'warning' | 'danger';
type Row = {
    id: number;
    occurredAt: string;
    userName: string | null;
    userEmail: string | null;
    userWhere: string | null;
    result: Result;
    resultLabel: string;
    ipAddress: string;
    city: string | null;
    region: string | null;
    countryCode: string | null;
    network: string | null;
    os: string | null;
    browser: string | null;
    session: string | null;
    sessionTone: Tone | null;
    lastActiveAt: string | null;
};
type Props = LogProps<Row> & { results: { value: Result; label: string }[] };

const outcomes = {
    succeeded: { icon: CircleCheck, tone: 'success' },
    failed: { icon: KeyRound, tone: 'warning' },
    two_factor_failed: { icon: ShieldX, tone: 'warning' },
    locked_out: { icon: LockKeyhole, tone: 'danger' },
} as const;

const countries = new Intl.DisplayNames(['en'], { type: 'region' });

function join(parts: (string | null)[]): string | null {
    return parts.filter(Boolean).join(' · ') || null;
}

function place(row: Row): string | null {
    const country = row.countryCode ? countries.of(row.countryCode) : null;

    return join([
        [row.city, row.region].filter(Boolean).join(', ') || null,
        country ?? null,
    ]);
}

const muted = 'text-muted-foreground @max-3xl:text-xs';

function Account({ event }: { event: Row }) {
    const initials = useInitials();
    return (
        <div className="flex items-center gap-3 whitespace-normal">
            <span
                aria-hidden
                className="grid size-9 shrink-0 place-items-center rounded-full bg-primary/10 text-xs font-semibold text-primary"
            >
                {event.userName ? (
                    initials(event.userName)
                ) : (
                    <UserRound className="size-4" />
                )}
            </span>
            <div className="min-w-0 wrap-anywhere">
                <p className="font-medium">{event.userName ?? 'No account'}</p>
                <p className="text-xs text-muted-foreground">
                    {event.userEmail ?? 'Unknown email'}
                    {event.userWhere && ` | ${event.userWhere}`}
                </p>
            </div>
        </div>
    );
}

function Connection({ event }: { event: Row }) {
    const Icon = !event.os
        ? Globe
        : /android|ios|iphone|ipad/i.test(event.os)
          ? Smartphone
          : Monitor;
    return (
        <div className="flex items-center gap-2.5 whitespace-normal">
            <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary">
                <Icon aria-hidden className="size-4.5" />
            </span>
            <div className="min-w-0 space-y-1 wrap-anywhere">
                <p className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span className="font-medium">
                        {event.browser ?? event.os ?? 'Unknown device'}
                    </span>
                    {event.browser && event.os && (
                        <span className="rounded-md border bg-muted/50 px-1.5 py-0.5 text-[11px] leading-none text-muted-foreground">
                            {event.os}
                        </span>
                    )}
                </p>
                <p className="text-xs text-muted-foreground">
                    <span className="font-mono">
                        <span className="sr-only">IP address </span>
                        {event.ipAddress}
                    </span>
                </p>
            </div>
        </div>
    );
}

const columns: ColumnDef<Row>[] = [
    {
        accessorKey: 'userName',
        header: 'Account',
        cell: ({ row }) => <Account event={row.original} />,
    },
    {
        accessorKey: 'result',
        header: 'Result',
        cell: ({ row: { original: event } }) => (
            <StatusBadge tone={outcomes[event.result].tone}>
                {event.resultLabel}
            </StatusBadge>
        ),
    },
    {
        accessorKey: 'session',
        header: 'Session',
        cell: ({ row: { original: event } }) =>
            event.session ? (
                <div className="grid gap-0.5 whitespace-normal">
                    <span>
                        <StatusBadge tone={event.sessionTone ?? 'neutral'}>
                            {event.session}
                        </StatusBadge>
                    </span>
                    {event.lastActiveAt && (
                        <span className="text-xs text-muted-foreground">
                            Last active <DateText value={event.lastActiveAt} />
                        </span>
                    )}
                </div>
            ) : (
                <span className={muted}>No session</span>
            ),
    },
    {
        id: 'device',
        header: 'Device & IP',
        cell: ({ row }) => <Connection event={row.original} />,
    },
    {
        id: 'location',
        header: 'Location & network',
        cell: ({ row: { original: event } }) => (
            <div className="grid gap-0.5 wrap-anywhere whitespace-normal">
                <span>
                    {place(event) ?? (
                        <span className="text-muted-foreground">
                            Unknown location
                        </span>
                    )}
                </span>
                <span className="text-xs text-muted-foreground">
                    {event.network || 'Unknown network'}
                </span>
            </div>
        ),
    },
    {
        id: 'occurred_at',
        accessorKey: 'occurredAt',
        header: 'Attempt (MYT)',
        enableSorting: true,
        cell: ({ row }) => (
            <span className={`${muted} tabular-nums`}>
                <DateText value={row.original.occurredAt} />
            </span>
        ),
    },
];

export default function SignInLog({ results, ...log }: Props) {
    return (
        <SystemPage
            title="Sign-in log"
            description="Sign-in attempts and session activity over the last 90 days. All times are in MYT."
        >
            <LogDirectory
                {...log}
                label="Sign-in attempts"
                columns={columns}
                route={index}
                tabs={results.map((result) => ({
                    ...result,
                    icon: outcomes[result.value].icon,
                }))}
                statusKey="result"
                searchLabel="Search by name, exact email or IP address"
                noun={['attempt', 'attempts']}
                icon={History}
                emptyTitle="No sign-in attempts yet"
                emptyDescription="Successful and unsuccessful attempts will appear here."
            />
        </SystemPage>
    );
}
