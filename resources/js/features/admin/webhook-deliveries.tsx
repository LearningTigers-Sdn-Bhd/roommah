import { router, usePage } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { ListFilter, SearchX, Send, Zap } from 'lucide-react';
import type { ReactNode } from 'react';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { FilterSelect } from '@/components/app/filter-select';
import { RowsSummary, sizeQuery } from '@/components/app/rows-summary';
import type { RowsPagination } from '@/components/app/rows-summary';
import { Button } from '@/components/ui/button';
import { DeliveryStatusBadge } from '@/features/admin/delivery-status';
import type { DeliveryStatus } from '@/features/admin/delivery-status';
import { WebhookDeliveryDialog } from '@/features/admin/webhook-delivery-dialog';
import type { DeliveryDetail } from '@/features/admin/webhook-delivery-dialog';
import type { RouteDefinition } from '@/wayfinder';

type Delivery = {
    id: number;
    event: string;
    isTest: boolean;
    status: DeliveryStatus;
    attempts: number;
    responseStatus: number | null;
    error: string | null;
    createdAt: string | null;
    endpointName: string;
    propertyName: string;
};
type Option = { value: string; label: string };
type Query = Record<string, string | number | null | undefined>;

export type DeliveriesProps = {
    deliveries: RowsPagination & { data: Delivery[] };
    selectedDelivery: DeliveryDetail | null;
};

const columns = (
    open: (id: number) => void,
    showEndpoint: boolean,
): ColumnDef<Delivery>[] => [
    {
        accessorKey: 'event',
        header: 'Event',
        cell: ({ row: { original: delivery } }) => (
            <button
                type="button"
                className="cursor-pointer text-left font-medium hover:underline"
                onClick={() => open(delivery.id)}
            >
                {delivery.event}
                {delivery.isTest && ' (test)'}
            </button>
        ),
    },
    ...(showEndpoint
        ? [
              {
                  accessorKey: 'endpointName',
                  header: 'Endpoint',
                  cell: ({ row: { original: delivery } }) => (
                      <div>
                          <p>{delivery.endpointName}</p>
                          <p className="text-xs text-muted-foreground">
                              {delivery.propertyName}
                          </p>
                      </div>
                  ),
              } satisfies ColumnDef<Delivery>,
          ]
        : []),
    {
        accessorKey: 'status',
        header: 'Result',
        cell: ({ row: { original: delivery } }) => (
            <div className="flex items-center gap-2">
                <DeliveryStatusBadge status={delivery.status} />
                <span className="text-xs text-muted-foreground">
                    {delivery.responseStatus
                        ? `HTTP ${delivery.responseStatus}`
                        : delivery.error}
                </span>
            </div>
        ),
    },
    { accessorKey: 'attempts', header: 'Tries' },
    {
        accessorKey: 'createdAt',
        header: 'Created',
        cell: ({ row }) =>
            row.original.createdAt && (
                <DateText value={row.original.createdAt} />
            ),
    },
];

/** The filters, table and detail dialog of a list of deliveries. */
export function WebhookDeliveries({
    deliveries,
    selectedDelivery,
    route,
    filters,
    events,
    statuses,
    endpoints,
}: DeliveriesProps & {
    route: (options: { query: Query }) => RouteDefinition<'get'>;
    filters: Record<string, string | number | null>;
    events: Option[];
    statuses: Option[];
    /** Adds the endpoint filter and column. An endpoint's own page leaves it out. */
    endpoints?: Option[];
}) {
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);
    const filtered = Object.values(filters).some(Boolean);
    const size = sizeQuery(deliveries.per_page);

    function visit(query: Query, only?: string[]) {
        router.get(
            route({ query }).url,
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                ...(only && { only }),
            },
        );
    }
    // Opening or closing one delivery keeps the page of the list.
    const select = (id: number | null) =>
        visit(
            {
                ...filters,
                ...size,
                page: deliveries.current_page,
                delivery: id,
            },
            ['selectedDelivery'],
        );
    const selects: {
        key: string;
        label: string;
        all: string;
        icon: typeof Zap;
        options: Option[] | undefined;
    }[] = [
        {
            key: 'endpoint',
            label: 'Endpoint',
            all: 'All endpoints',
            icon: Send,
            options: endpoints,
        },
        {
            key: 'event',
            label: 'Event',
            all: 'All events',
            icon: Zap,
            options: events,
        },
        {
            key: 'status',
            label: 'Result',
            all: 'All results',
            icon: ListFilter,
            options: statuses,
        },
    ];
    const reset: ReactNode = filtered && (
        <Button variant="ghost" onClick={() => visit(size)}>
            Reset filters
        </Button>
    );

    return (
        <>
            <div className="flex flex-wrap items-center gap-2">
                {selects.map(
                    (item) =>
                        item.options && (
                            <div key={item.key} className="w-full @xl:w-56">
                                <FilterSelect
                                    label={item.label}
                                    icon={item.icon}
                                    value={String(filters[item.key] ?? '')}
                                    onChange={(value) =>
                                        visit({
                                            ...filters,
                                            ...size,
                                            [item.key]: value || null,
                                        })
                                    }
                                >
                                    <option value="">{item.all}</option>
                                    {item.options.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </FilterSelect>
                            </div>
                        ),
                )}
                {reset}
            </div>
            <DataTable
                label="Webhook deliveries"
                columns={columns(select, endpoints !== undefined)}
                data={deliveries.data}
                getRowId={(row) => String(row.id)}
                server={{
                    route: ({ mergeQuery }) =>
                        route({
                            query: { ...filters, ...size, ...mergeQuery },
                        }),
                    pagination: deliveries,
                    paginationSummary: deliveries.total > 0 && (
                        <RowsSummary
                            pagination={deliveries}
                            noun={['delivery', 'deliveries']}
                            onSizeChange={(perPage) =>
                                visit({ ...filters, ...sizeQuery(perPage) })
                            }
                        />
                    ),
                }}
                empty={
                    <EmptyState
                        icon={filtered ? SearchX : Send}
                        title={
                            filtered
                                ? 'No deliveries match'
                                : 'No deliveries yet'
                        }
                        description={
                            filtered
                                ? 'Try another event or result.'
                                : 'A delivery appears when an event is sent to an endpoint.'
                        }
                    />
                }
            />
            <WebhookDeliveryDialog
                delivery={selectedDelivery}
                locked={locked}
                onClose={() => select(null)}
            />
        </>
    );
}
