import { Head, router, usePage } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import {
    Ban,
    Check,
    CircleCheck,
    CircleSlash,
    ExternalLink,
    Hourglass,
    List,
    MapPin,
    Pencil,
    Plus,
    Search,
    SearchX,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { DataTable } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { Hint } from '@/components/app/hint';
import { OfficeTabs } from '@/components/app/office-tabs';
import { RowsSummary, sizeQuery } from '@/components/app/rows-summary';
import type { RowsPagination } from '@/components/app/rows-summary';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NearbyPlaceDialog } from '@/features/admin/nearby-place-dialog';
import { approve, index, reject } from '@/routes/admin/nearby-places';

type Status = 'pending' | 'approved' | 'rejected';
type Place = {
    id: number;
    name: string;
    googleMapsUrl: string;
    latitude: string;
    longitude: string;
    status: Status;
    statusLabel: string;
    propertyCount: number;
    suggestedBy: string | null;
};
type Props = {
    places: RowsPagination & { data: Place[] };
    filters: { search: string | null; status: string | null };
    counts: Partial<Record<Status, number>>;
};

const tone = {
    pending: 'warning',
    approved: 'success',
    rejected: 'danger',
} as const;
const tabs = [
    { value: 'pending', label: 'Pending', icon: Hourglass },
    { value: 'approved', label: 'Approved', icon: CircleCheck },
    { value: 'rejected', label: 'Rejected', icon: CircleSlash },
] as const;

const columns = (onRename?: (place: Place) => void): ColumnDef<Place>[] => [
    {
        accessorKey: 'name',
        header: 'Place',
        cell: ({ row: { original: place } }) => (
            <a
                href={place.googleMapsUrl}
                target="_blank"
                rel="noopener noreferrer"
                title="Open in Google Maps"
                className="inline-flex min-w-44 items-center gap-1.5 font-medium whitespace-normal text-primary hover:underline"
            >
                <span className="wrap-anywhere">{place.name}</span>
                <ExternalLink className="size-3.5 shrink-0" />
            </a>
        ),
    },
    {
        id: 'coordinates',
        header: 'Coordinates',
        cell: ({ row: { original: place } }) => (
            <span className="text-muted-foreground tabular-nums">
                {place.latitude}, {place.longitude}
            </span>
        ),
    },
    {
        accessorKey: 'status',
        header: 'Status',
        cell: ({ row: { original: place } }) => (
            <StatusBadge tone={tone[place.status]}>
                {place.statusLabel}
            </StatusBadge>
        ),
    },
    {
        accessorKey: 'propertyCount',
        header: 'Properties',
        cell: ({ row }) => (
            <span className="tabular-nums">{row.original.propertyCount}</span>
        ),
    },
    {
        accessorKey: 'suggestedBy',
        header: 'Suggested by',
        cell: ({ row }) =>
            row.original.suggestedBy ?? (
                <span className="text-muted-foreground">Platform</span>
            ),
    },
    ...(onRename
        ? [
              {
                  id: 'actions',
                  header: () => (
                      <span className="block text-right">Actions</span>
                  ),
                  cell: ({ row }) => (
                      <PlaceActions place={row.original} onRename={onRename} />
                  ),
              } satisfies ColumnDef<Place>,
          ]
        : []),
];

function PlaceActions({
    place,
    onRename,
}: {
    place: Place;
    onRename: (place: Place) => void;
}) {
    const [busy, setBusy] = useState(false);
    const send = (route: ReturnType<typeof approve>) =>
        router.put(
            route.url,
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );
    const icon = {
        size: 'icon',
        variant: 'outline',
        className: 'size-8',
        disabled: busy,
    } as const;

    return (
        <div className="flex justify-end gap-2">
            {place.status !== 'approved' && (
                <Hint label="Approve">
                    <Button
                        {...icon}
                        className="size-8 text-emerald-700 hover:text-emerald-700 dark:text-emerald-400"
                        aria-label={`Approve ${place.name}`}
                        onClick={() => send(approve(place.id))}
                    >
                        <Check />
                    </Button>
                </Hint>
            )}
            <Hint label="Edit">
                <Button
                    {...icon}
                    aria-label={`Edit ${place.name}`}
                    onClick={() => onRename(place)}
                >
                    <Pencil />
                </Button>
            </Hint>
            {place.status !== 'rejected' && (
                <Hint label="Reject">
                    <ConfirmButton
                        {...icon}
                        className="size-8 text-destructive hover:text-destructive"
                        aria-label={`Reject ${place.name}`}
                        title={`Reject ${place.name}?`}
                        description="It is also removed from every property that shows it."
                        confirmLabel="Reject"
                        onConfirm={() => send(reject(place.id))}
                    >
                        <Ban />
                    </ConfirmButton>
                </Hint>
            )}
        </div>
    );
}

export default function NearbyPlaces({ places, filters, counts }: Props) {
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);
    const [search, setSearch] = useState(filters.search ?? '');
    // null is closed, 'new' adds, a place renames it.
    const [editing, setEditing] = useState<Place | 'new' | null>(null);
    const timer = useRef<number | undefined>(undefined);
    const filtered = Boolean(filters.search || filters.status);
    const size = sizeQuery(places.per_page);
    const total = Object.values(counts).reduce<number>(
        (sum, n) => sum + (n ?? 0),
        0,
    );
    useEffect(() => () => window.clearTimeout(timer.current), []);

    function visit(query: Record<string, string | number | null | undefined>) {
        window.clearTimeout(timer.current);
        router.get(
            index.url({ query }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }
    function find(value: string) {
        window.clearTimeout(timer.current);
        setSearch(value);
        timer.current = window.setTimeout(
            () => visit({ ...size, ...filters, search: value || null }),
            300,
        );
    }
    function clear() {
        setSearch('');
        visit(size);
    }

    const add = !locked && (
        <Button className="h-9 rounded-lg" onClick={() => setEditing('new')}>
            <Plus />
            Add place
        </Button>
    );

    return (
        <div className="@container grid min-w-0 grid-cols-1 gap-3 py-4">
            <Head title="Nearby places" />
            <header className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-[22px] font-semibold tracking-tight">
                        Nearby places
                    </h1>
                    <p className="text-[13px] text-muted-foreground">
                        One shared list. Properties show the approved places on
                        their booking website.
                    </p>
                </div>
                {add}
            </header>
            <OfficeTabs
                label="Filter by status"
                variant="segmented"
                items={[{ value: '', label: 'All', icon: List }, ...tabs].map(
                    ({ value, label, icon }) => ({
                        label,
                        icon,
                        count: value ? (counts[value as Status] ?? 0) : total,
                        attention: value === 'pending',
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
            <div role="search" className="relative">
                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <Input
                    type="search"
                    aria-label="Search places"
                    placeholder="Search by name"
                    maxLength={255}
                    className="h-9 rounded-lg pl-9 shadow-none"
                    value={search}
                    onChange={(event) => find(event.target.value)}
                />
            </div>
            <DataTable
                label="Nearby places"
                columns={columns(locked ? undefined : setEditing)}
                data={places.data}
                getRowId={(row) => String(row.id)}
                server={{
                    route: ({ mergeQuery }) => {
                        window.clearTimeout(timer.current);
                        return index({
                            query: { ...filters, ...size, ...mergeQuery },
                        });
                    },
                    pagination: places,
                    paginationSummary: places.total > 0 && (
                        <RowsSummary
                            pagination={places}
                            noun={['place', 'places']}
                            onSizeChange={(per_page) =>
                                visit({ ...filters, per_page })
                            }
                        />
                    ),
                }}
                empty={
                    <EmptyState
                        icon={filtered ? SearchX : MapPin}
                        title={
                            filtered
                                ? 'No matching places'
                                : 'No nearby places yet'
                        }
                        description={
                            filtered
                                ? 'Try another search or status.'
                                : 'Add a place for properties to show to guests.'
                        }
                    >
                        {filtered ? (
                            <Button variant="outline" onClick={clear}>
                                Reset filters
                            </Button>
                        ) : (
                            add
                        )}
                    </EmptyState>
                }
            />
            {editing && (
                <NearbyPlaceDialog
                    place={editing === 'new' ? undefined : editing}
                    close={() => setEditing(null)}
                />
            )}
        </div>
    );
}
