import { Head, router, usePage, Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import {
    CircleCheck,
    CirclePause,
    Handshake,
    List,
    LoaderCircle,
    MailOpen,
    RotateCcw,
    Search,
    SearchX,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { DataTable } from '@/components/app/data-table';
import { RowsSummary, sizeQuery } from '@/components/app/rows-summary';
import type { RowsPagination } from '@/components/app/rows-summary';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { OfficeTabs } from '@/components/app/office-tabs';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { AddPartnerMenu } from '@/features/admin/add-partner-menu';
import { SignInMessageDialog } from '@/features/admin/sign-in-message-dialog';
import { PartnerActions } from '@/features/admin/partner-actions';
import type { PartnerRow as Row } from '@/features/admin/partner-actions';
import { index } from '@/routes/admin/partners';
import { index as propertiesIndex } from '@/routes/admin/properties';

type Filters = { search: string | null; status: string | null };
type Props = {
    partners: RowsPagination & { data: Row[] };
    filters: Filters;
    counts: Partial<Record<Row['status'], number>>;
};

const tabs = [
    { value: 'active', label: 'Active', icon: CircleCheck },
    { value: 'invited', label: 'Invited', icon: MailOpen },
    { value: 'suspended', label: 'Suspended', icon: CirclePause },
] as const;
const tones = {
    active: 'success',
    invited: 'warning',
    suspended: 'danger',
    revoked: 'neutral',
} as const;

const columns = (
    onShowSignIn?: (message: string) => void,
): ColumnDef<Row>[] => [
    {
        accessorKey: 'name',
        header: 'Partner',
        cell: ({ row }) => (
            <span className="block max-w-72 min-w-36 font-medium wrap-anywhere whitespace-normal">
                {row.original.name}
            </span>
        ),
    },
    {
        accessorKey: 'email',
        header: 'Email',
        cell: ({ row }) => row.original.email ?? '—',
    },
    {
        accessorKey: 'status',
        header: 'Status',
        cell: ({ row: { original: partner } }) => (
            <>
                <StatusBadge tone={tones[partner.status]}>
                    <span className="capitalize">{partner.status}</span>
                </StatusBadge>
                {partner.invitationExpiresAt && (
                    <div className="mt-1 text-xs text-muted-foreground">
                        Expires <DateText value={partner.invitationExpiresAt} />
                    </div>
                )}
            </>
        ),
    },
    {
        accessorKey: 'propertyCount',
        header: 'Properties',
        cell: ({ row: { original: partner } }) =>
            partner.propertyCount > 0 ? (
                <Link
                    href={propertiesIndex({
                        query: { partner: partner.id },
                    })}
                    aria-label={`View ${partner.propertyCount} properties of ${partner.name}`}
                    className="text-primary tabular-nums hover:underline"
                >
                    {partner.propertyCount}
                </Link>
            ) : (
                <span className="text-muted-foreground tabular-nums">0</span>
            ),
    },
    {
        id: 'actions',
        header: () => <span className="block text-right">Actions</span>,
        cell: ({ row }) =>
            onShowSignIn ? (
                <PartnerActions
                    partner={row.original}
                    onShowSignIn={onShowSignIn}
                />
            ) : null,
    },
];

export default function PartnersIndex({ partners, filters, counts }: Props) {
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);
    const [search, setSearch] = useState(filters.search ?? '');
    const [busy, setBusy] = useState(false);
    const [signIn, setSignIn] = useState<string | null>(null);
    const timer = useRef<number | undefined>(undefined);
    const filtered = Boolean(filters.search || filters.status);
    const matching = Object.values(counts).reduce<number>(
        (sum, n) => sum + (n ?? 0),
        0,
    );
    useEffect(() => () => window.clearTimeout(timer.current), []);
    const size = sizeQuery(partners.per_page);

    function find(value: string) {
        window.clearTimeout(timer.current);
        setSearch(value);
        timer.current = window.setTimeout(() => {
            router.get(
                index.url({
                    query: {
                        ...size,
                        search: value || null,
                        status: filters.status,
                    },
                }),
                {},
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                    onStart: () => setBusy(true),
                    onFinish: () => setBusy(false),
                },
            );
        }, 300);
    }
    function clear() {
        window.clearTimeout(timer.current);
        setSearch('');
        router.get(index.url({ query: size }), {}, { preserveState: true });
    }

    return (
        <div className="@container grid min-w-0 grid-cols-1 gap-3 py-4">
            <Head title="Partners" />
            <header className="grid grid-cols-[1fr_auto] items-center gap-x-2 [&_button]:h-9">
                <h1 className="text-[22px] font-semibold tracking-tight">
                    Partners
                </h1>
                {!locked && (
                    <div className="col-start-2 row-start-1 @xl:row-span-2">
                        <AddPartnerMenu onAdded={setSignIn} />
                    </div>
                )}
                <p className="col-span-full row-start-2 text-[13px] text-muted-foreground @xl:col-span-1">
                    Distribution and support partners and the properties they
                    manage.
                </p>
            </header>
            <OfficeTabs
                label="Filter by status"
                variant="segmented"
                items={[{ value: '', label: 'All', icon: List }, ...tabs].map(
                    ({ value, label, icon }) => ({
                        label,
                        icon,
                        count: value
                            ? (counts[value as Row['status']] ?? 0)
                            : matching,
                        active: (filters.status ?? '') === value,
                        href: index({
                            query: {
                                ...size,
                                search: search || null,
                                status: value || null,
                            },
                        }),
                        preserveScroll: true,
                        preserveState: true,
                        onBefore: () => {
                            window.clearTimeout(timer.current);
                        },
                    }),
                )}
            />
            <div className="flex flex-wrap items-center gap-3">
                <div role="search" className="relative min-w-0 flex-1">
                    {busy ? (
                        <LoaderCircle className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 animate-spin text-primary" />
                    ) : (
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    )}
                    <Input
                        type="search"
                        aria-label="Search partners"
                        placeholder="Search by name or email"
                        maxLength={150}
                        className="h-9 rounded-lg pl-9 shadow-none"
                        value={search}
                        onChange={(event) => find(event.target.value)}
                    />
                </div>
                {filtered && (
                    <div className="flex items-center gap-3 text-[13px]">
                        <span role="status" className="text-muted-foreground">
                            {partners.total}{' '}
                            {partners.total === 1 ? 'match' : 'matches'}
                        </span>
                        <button
                            type="button"
                            onClick={clear}
                            className="inline-flex cursor-pointer items-center gap-1.5 border-l pl-3 font-medium text-primary hover:underline"
                        >
                            <RotateCcw className="size-3.5" />
                            Reset filters
                        </button>
                    </div>
                )}
            </div>
            <DataTable
                label="Partners"
                columns={columns(locked ? undefined : setSignIn)}
                data={partners.data}
                getRowId={(row) => String(row.id)}
                server={{
                    route: ({ mergeQuery }) => {
                        window.clearTimeout(timer.current);
                        return index({
                            query: { ...filters, ...size, ...mergeQuery },
                        });
                    },
                    pagination: partners,
                    paginationSummary: partners.total > 0 && (
                        <RowsSummary
                            pagination={partners}
                            noun={['partner', 'partners']}
                            onSizeChange={(per_page) =>
                                router.get(
                                    index.url({
                                        query: { ...filters, per_page },
                                    }),
                                    {},
                                    {
                                        preserveState: true,
                                        preserveScroll: true,
                                    },
                                )
                            }
                        />
                    ),
                }}
                empty={
                    <EmptyState
                        icon={filtered ? SearchX : Handshake}
                        title={
                            filtered
                                ? 'No matching partners'
                                : 'No partners yet'
                        }
                        description={
                            filtered
                                ? 'Try a different search or reset your filters.'
                                : locked
                                  ? 'Enable two-factor authentication before adding a partner.'
                                  : 'Add a partner, then assign properties to them.'
                        }
                    >
                        {filtered ? (
                            <Button variant="outline" onClick={clear}>
                                Reset filters
                            </Button>
                        ) : (
                            !locked && <AddPartnerMenu onAdded={setSignIn} />
                        )}
                    </EmptyState>
                }
            />
            <SignInMessageDialog
                message={signIn}
                onClose={() => setSignIn(null)}
            />
        </div>
    );
}
