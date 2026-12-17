import { Head, Link, router, usePage } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import {
    Activity,
    Building2,
    Ellipsis,
    Pencil,
    Plus,
    Search,
    SearchX,
    Trash2,
    TriangleAlert,
    Webhook,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { DataTable } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { FilterSelect } from '@/components/app/filter-select';
import { RowsSummary, sizeQuery } from '@/components/app/rows-summary';
import type { RowsPagination } from '@/components/app/rows-summary';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    DeleteEndpointDialog,
    EndpointSwitch,
    endpointWarning,
} from '@/features/admin/webhook-endpoint';
import type { Endpoint } from '@/features/admin/webhook-endpoint';
import { WebhookEndpointDialog } from '@/features/admin/webhook-endpoint-dialog';
import { WebhookSecretDialog } from '@/features/admin/webhook-secret-dialog';
import { WebhooksHeader } from '@/features/admin/webhooks-header';
import { index, show } from '@/routes/admin/webhooks';

type Option = { value: string; label: string };
type State = 'on' | 'off' | 'disabled' | 'failing';
type Props = {
    endpoints: RowsPagination & { data: Endpoint[] };
    filters: {
        search: string | null;
        state: State | null;
        property: number | null;
    };
    properties: Option[];
    allProperties: Option[];
    events: Option[];
};

const columns = (
    locked: boolean,
    edit: (endpoint: Endpoint) => void,
    remove: (endpoint: Endpoint) => void,
): ColumnDef<Endpoint>[] => [
    {
        id: 'on',
        header: 'On',
        cell: ({ row }) => (
            <EndpointSwitch endpoint={row.original} locked={locked} />
        ),
    },
    {
        accessorKey: 'name',
        header: 'Name',
        cell: ({ row: { original: endpoint } }) => (
            <div>
                <Link
                    href={show(endpoint.id)}
                    className="font-medium hover:underline"
                >
                    {endpoint.name}
                </Link>
                {endpointWarning(endpoint) && (
                    <p className="flex items-center gap-1 text-xs text-amber-700 dark:text-amber-300">
                        <TriangleAlert aria-hidden className="size-3" />
                        {endpointWarning(endpoint)}
                    </p>
                )}
            </div>
        ),
    },
    {
        accessorKey: 'url',
        header: 'URL',
        cell: ({ row }) => (
            <span className="block max-w-72 truncate font-mono text-xs">
                {row.original.url}
            </span>
        ),
    },
    { accessorKey: 'propertyName', header: 'Property' },
    {
        id: 'events',
        header: () => <span className="block text-right">Events</span>,
        cell: ({ row }) => (
            <span className="block text-right tabular-nums">
                {row.original.events.length}
            </span>
        ),
    },
    {
        id: 'actions',
        header: () => <span className="block text-right">Actions</span>,
        cell: ({ row: { original: endpoint } }) =>
            !locked && (
                <div className="flex justify-end">
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                size="icon"
                                variant="ghost"
                                className="size-8"
                                aria-label={`Actions for ${endpoint.name}`}
                            >
                                <Ellipsis />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem onSelect={() => edit(endpoint)}>
                                <Pencil />
                                Edit
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                variant="destructive"
                                onSelect={() => remove(endpoint)}
                            >
                                <Trash2 />
                                Delete
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            ),
    },
];

export default function Webhooks({
    endpoints,
    filters,
    properties,
    allProperties,
    events,
}: Props) {
    // null is closed, 'new' adds, an endpoint edits it.
    const [editing, setEditing] = useState<Endpoint | 'new' | null>(null);
    const [deleting, setDeleting] = useState<Endpoint | null>(null);
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);
    const [search, setSearch] = useState(filters.search ?? '');
    const timer = useRef<number | undefined>(undefined);
    const filtered = Boolean(
        filters.search || filters.state || filters.property,
    );
    const size = sizeQuery(endpoints.per_page);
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

    return (
        <div className="@container grid min-w-0 grid-cols-1 gap-3 py-4">
            <Head title="Webhooks" />
            <WebhooksHeader
                active="endpoints"
                action={
                    !locked && (
                        <Button
                            className="h-9 rounded-lg"
                            onClick={() => setEditing('new')}
                        >
                            <Plus />
                            Add endpoint
                        </Button>
                    )
                }
            />
            <div className="grid gap-2 @xl:grid-cols-[1fr_14rem_11rem]">
                <div role="search" className="relative">
                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        type="search"
                        aria-label="Search endpoints"
                        placeholder="Search by name or URL"
                        maxLength={255}
                        className="h-9 rounded-lg pl-9 shadow-none"
                        value={search}
                        onChange={(event) => find(event.target.value)}
                    />
                </div>
                <FilterSelect
                    label="Property"
                    icon={Building2}
                    value={String(filters.property ?? '')}
                    onChange={(property) =>
                        visit({
                            ...size,
                            ...filters,
                            search: search || null,
                            property: property || null,
                        })
                    }
                >
                    <option value="">All properties</option>
                    {properties.map((property) => (
                        <option key={property.value} value={property.value}>
                            {property.label}
                        </option>
                    ))}
                </FilterSelect>
                <FilterSelect
                    label="State"
                    icon={Activity}
                    value={filters.state ?? ''}
                    onChange={(state) =>
                        visit({
                            ...size,
                            ...filters,
                            search: search || null,
                            state: state || null,
                        })
                    }
                >
                    <option value="">All states</option>
                    <option value="on">On</option>
                    <option value="failing">Failing</option>
                    <option value="disabled">Disabled</option>
                    <option value="off">Off</option>
                </FilterSelect>
            </div>
            <DataTable
                label="Webhook endpoints"
                columns={columns(locked, setEditing, setDeleting)}
                data={endpoints.data}
                getRowId={(row) => String(row.id)}
                server={{
                    route: ({ mergeQuery }) => {
                        window.clearTimeout(timer.current);

                        return index({
                            query: { ...filters, ...size, ...mergeQuery },
                        });
                    },
                    pagination: endpoints,
                    paginationSummary: endpoints.total > 0 && (
                        <RowsSummary
                            pagination={endpoints}
                            noun={['endpoint', 'endpoints']}
                            onSizeChange={(perPage) =>
                                visit({
                                    ...filters,
                                    ...sizeQuery(perPage),
                                })
                            }
                        />
                    ),
                }}
                empty={
                    <EmptyState
                        icon={filtered ? SearchX : Webhook}
                        title={
                            filtered
                                ? 'No endpoints match'
                                : 'No webhook endpoints yet'
                        }
                        description={
                            filtered
                                ? 'Try another name, property or state.'
                                : 'Add an HTTPS address to start sending events.'
                        }
                    >
                        {filtered && (
                            <Button variant="outline" onClick={clear}>
                                Reset filters
                            </Button>
                        )}
                    </EmptyState>
                }
            />
            {editing && (
                <WebhookEndpointDialog
                    endpoint={editing === 'new' ? undefined : editing}
                    properties={allProperties}
                    events={events}
                    onClose={() => setEditing(null)}
                />
            )}
            <DeleteEndpointDialog
                endpoint={deleting}
                onClose={() => setDeleting(null)}
            />
            <WebhookSecretDialog />
        </div>
    );
}
