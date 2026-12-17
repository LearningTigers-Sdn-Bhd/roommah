import { Head, Link, router, usePage } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import {
    Building2,
    CircleCheck,
    Hourglass,
    List,
    Rocket,
    CirclePause,
    Handshake,
    LoaderCircle,
    RotateCcw,
    Search,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { DataTable } from '@/components/app/data-table';
import { RowsSummary, sizeQuery } from '@/components/app/rows-summary';
import { EmptyState } from '@/components/app/empty-state';
import { FilterSelect } from '@/components/app/filter-select';
import { OfficeTabs } from '@/components/app/office-tabs';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { CreatePropertyDialog } from '@/features/admin/create-property-dialog';
import { formatDate } from '@/lib/format-date';
import { index, show } from '@/routes/admin/properties';

type Row = App.Data.Property.AdminPropertyRowData;
type Option = { value: string; label: string };
type Filters = Record<
    'search' | 'status' | 'type' | 'partner' | 'sort',
    string | null
>;
type Props = {
    properties: {
        data: Row[];
        per_page: number;
        from: number | null;
        to: number | null;
        current_page: number;
        last_page: number;
        total: number;
    };
    filters: Filters;
    matchingTotal: number;
    statuses: (Option & { count: number })[];
    types: Option[];
    countryCodes: string[];
    partners: { id: number; name: string }[];
};

const directoryProps = ['properties', 'filters', 'matchingTotal', 'statuses'];

const statusIcons: Record<string, typeof List> = {
    live: CircleCheck,
    pending_approval: Hourglass,
    onboarding: Rocket,
    suspended: CirclePause,
};
const dots = {
    live: 'bg-emerald-500',
    pending_approval: 'bg-amber-500',
    onboarding: 'bg-primary',
    suspended: 'bg-rose-500',
};
const date = new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium' });
const columns: ColumnDef<Row>[] = [
    {
        accessorKey: 'code',
        header: 'Code',
        enableSorting: true,
        cell: ({ row: { original: property } }) => (
            <Link
                href={show(property.code)}
                className="font-mono text-xs text-muted-foreground hover:underline"
            >
                {property.code}
            </Link>
        ),
    },
    {
        accessorKey: 'name',
        header: 'Property',
        enableSorting: true,
        cell: ({ row: { original: property } }) => (
            <Link
                href={show(property.code)}
                className="block max-w-72 min-w-36 font-medium wrap-anywhere whitespace-normal text-primary hover:underline"
            >
                {property.name}
            </Link>
        ),
    },
    {
        accessorKey: 'status',
        header: 'Status',
        cell: ({
            row: {
                original: { status },
            },
        }) => (
            <span className="inline-flex items-center gap-2">
                <span className={`size-2 rounded-full ${dots[status]}`} />
                {status[0].toUpperCase() + status.slice(1).replaceAll('_', ' ')}
            </span>
        ),
    },
    {
        accessorKey: 'type',
        header: 'Type',
        cell: ({ row }) => (
            <span className="capitalize">
                {row.original.type?.replaceAll('_', ' ') ?? '—'}
            </span>
        ),
    },
    {
        accessorKey: 'city',
        header: 'Location',
        cell: ({ row: { original: property } }) =>
            [property.city, property.country_code].filter(Boolean).join(', ') ||
            '—',
    },
    {
        accessorKey: 'owner_name',
        header: 'Owner',
        cell: ({ row }) =>
            row.original.owner_name ?? (
                <span className="text-muted-foreground">Unassigned</span>
            ),
    },
    {
        accessorKey: 'partner_name',
        header: 'Partner',
        cell: ({ row }) =>
            row.original.partner_name ?? (
                <span className="text-muted-foreground">Direct</span>
            ),
    },

    {
        accessorKey: 'created_at',
        header: 'Created',
        enableSorting: true,
        cell: ({
            row: {
                original: { created_at },
            },
        }) =>
            created_at ? (
                <Tooltip>
                    <TooltipTrigger asChild>
                        <time
                            tabIndex={0}
                            dateTime={created_at}
                            suppressHydrationWarning
                            className="cursor-help text-muted-foreground"
                        >
                            {date.format(new Date(created_at))}
                        </time>
                    </TooltipTrigger>
                    <TooltipContent>
                        {formatDate(
                            created_at,
                            date.resolvedOptions().timeZone,
                        )}
                    </TooltipContent>
                </Tooltip>
            ) : (
                '—'
            ),
    },
];

export default function PropertiesIndex({
    properties,
    filters,
    matchingTotal,
    statuses,
    types,
    countryCodes,
    partners,
}: Props) {
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);
    const [draft, setDraft] = useState(filters);
    const [busy, setBusy] = useState(false);
    const timer = useRef<number | undefined>(undefined);
    const filtered = Boolean(
        draft.search || draft.status || draft.type || draft.partner,
    );
    useEffect(() => () => window.clearTimeout(timer.current), []);

    const size = sizeQuery(properties.per_page);
    function apply(next: Filters, delay = false, rows = size) {
        window.clearTimeout(timer.current);
        setDraft(next);
        const visit = () => {
            router.get(
                index.url({ query: { ...rows, ...next, sort: filters.sort } }),
                {},
                {
                    preserveState: true,
                    preserveScroll: true,
                    only: directoryProps,
                    replace: delay,
                    onStart: () => setBusy(true),
                    onFinish: () => setBusy(false),
                },
            );
        };
        if (delay) timer.current = window.setTimeout(visit, 300);
        else visit();
    }
    function clear() {
        apply({
            search: null,
            status: null,
            type: null,
            partner: null,
            sort: filters.sort,
        });
    }

    return (
        <div className="@container grid min-w-0 grid-cols-1 gap-3 py-4">
            <Head title="Properties" />
            <header className="grid grid-cols-[1fr_auto] items-center gap-x-2 [&_button]:h-9">
                <h1 className="text-[22px] font-semibold tracking-tight">
                    Properties
                </h1>
                {!locked && (filtered || matchingTotal > 0) && (
                    <div className="col-start-2 row-start-1 @xl:row-span-2">
                        <CreatePropertyDialog
                            types={types}
                            countryCodes={countryCodes}
                        />
                    </div>
                )}
                <p className="col-span-full row-start-2 text-[13px] text-muted-foreground @xl:col-span-1">
                    Select a property to manage its settings, team and status.
                </p>
            </header>
            <OfficeTabs
                label="Filter by status"
                variant="segmented"
                items={[
                    { value: '', label: 'All', count: matchingTotal },
                    ...statuses,
                ].map(({ value, label, count }) => {
                    const next = { ...draft, status: value || null };
                    return {
                        label,
                        count,
                        icon: statusIcons[value] ?? List,
                        attention: value === 'pending_approval',
                        active: (filters.status ?? '') === value,
                        href: index({
                            query: {
                                ...size,
                                ...next,
                                sort: filters.sort,
                            },
                        }),
                        preserveScroll: true,
                        preserveState: true,
                        only: directoryProps,
                        onBefore: () => {
                            window.clearTimeout(timer.current);
                        },
                        onStart: () => setDraft(next),
                        title:
                            value === 'onboarding'
                                ? 'Property setup is still in progress.'
                                : value === 'pending_approval'
                                  ? 'Waiting for administrator review.'
                                  : undefined,
                    };
                })}
            />
            <form
                role="search"
                className="grid grid-cols-2 items-center gap-2 @2xl:grid-cols-[minmax(0,1fr)_22%_22%] @2xl:gap-3 @4xl:auto-cols-max @4xl:grid-flow-col @4xl:grid-cols-[minmax(0,1fr)_19%_19%]"
                onSubmit={(event) => {
                    event.preventDefault();
                    apply(draft);
                }}
            >
                <div className="relative col-span-2 min-w-0 @2xl:col-span-1">
                    {busy ? (
                        <LoaderCircle className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 animate-spin text-primary" />
                    ) : (
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    )}
                    <Input
                        type="search"
                        aria-label="Search properties"
                        placeholder="Search by code, name or city"
                        maxLength={150}
                        className="h-9 rounded-lg pl-9 shadow-none"
                        value={draft.search ?? ''}
                        onChange={(event) =>
                            apply(
                                {
                                    ...draft,
                                    search: event.target.value || null,
                                },
                                true,
                            )
                        }
                    />
                </div>
                {(
                    [
                        {
                            field: 'type',
                            label: 'Filter by type',
                            icon: Building2,
                            initial: 'All types',
                            options: types,
                        },
                        {
                            field: 'partner',
                            label: 'Filter by partner',
                            icon: Handshake,
                            initial: 'All partners',
                            options: [
                                { value: 'direct', label: 'Direct' },
                                ...partners.map((p) => ({
                                    value: String(p.id),
                                    label: p.name,
                                })),
                            ],
                        },
                    ] as const
                ).map(({ field, label, icon, initial, options }) => (
                    <FilterSelect
                        key={field}
                        label={label}
                        icon={icon}
                        value={draft[field] ?? ''}
                        onChange={(value) =>
                            apply({ ...draft, [field]: value || null })
                        }
                    >
                        <option value="">{initial}</option>
                        {options.map(({ value, label }) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </FilterSelect>
                ))}
                <div
                    inert={!filtered}
                    className={`col-span-full overflow-hidden transition-[max-width,max-height,opacity,margin] duration-250 ease-in-out motion-reduce:transition-none @4xl:col-span-1 ${filtered ? 'max-h-5 opacity-100 @4xl:max-h-10 @4xl:max-w-52' : '-mt-2 max-h-0 opacity-0 @2xl:-mt-3 @4xl:mt-0 @4xl:-ml-3 @4xl:max-h-10 @4xl:max-w-0'}`}
                >
                    <div className="flex items-center justify-between gap-3 text-[13px] whitespace-nowrap @4xl:w-52 @4xl:justify-end @4xl:pl-1">
                        <span role="status" className="text-muted-foreground">
                            {properties.total}{' '}
                            {properties.total === 1 ? 'match' : 'matches'}
                        </span>
                        <button
                            type="button"
                            onClick={clear}
                            className="inline-flex cursor-pointer items-center gap-1.5 pl-3 font-medium text-primary hover:underline focus-visible:-outline-offset-2 @4xl:border-l"
                        >
                            <RotateCcw className="size-3.5" />
                            Reset filters
                        </button>
                    </div>
                </div>
            </form>
            <DataTable
                label="Properties"
                columns={columns}
                data={properties.data}
                getRowId={(row) => row.code}
                server={{
                    route: ({ mergeQuery }) => {
                        window.clearTimeout(timer.current);
                        return index({
                            query: {
                                ...draft,
                                sort: filters.sort,
                                ...size,
                                ...mergeQuery,
                                ...(draft.search !== filters.search
                                    ? { page: 1 }
                                    : {}),
                            },
                        });
                    },
                    sort: filters.sort ?? '-created_at',
                    only: directoryProps,
                    pagination: properties,
                    paginationSummary: properties.total > 0 && (
                        <RowsSummary
                            pagination={properties}
                            noun={['property', 'properties']}
                            onSizeChange={(per_page) =>
                                apply(draft, false, { per_page })
                            }
                        />
                    ),
                }}
                empty={
                    <EmptyState
                        title={
                            filtered
                                ? 'No matching properties'
                                : locked
                                  ? 'No properties yet'
                                  : 'Add your first property'
                        }
                        description={
                            filtered
                                ? 'Try a different search or clear your filters.'
                                : locked
                                  ? 'Enable two-factor authentication before adding your first property.'
                                  : 'Select Add property to invite an owner and start onboarding.'
                        }
                    >
                        {!filtered && !locked && (
                            <CreatePropertyDialog
                                types={types}
                                countryCodes={countryCodes}
                            />
                        )}
                        {filtered && (
                            <Button variant="outline" onClick={clear}>
                                Clear filters
                            </Button>
                        )}
                    </EmptyState>
                }
            />
        </div>
    );
}
