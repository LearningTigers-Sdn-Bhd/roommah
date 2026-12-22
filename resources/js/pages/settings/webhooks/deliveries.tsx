import { Head, Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import {
    index as deliveriesRoute,
    show as deliveryRoute,
} from '@/actions/App/Http/Controllers/Webhooks/WebhookDeliveryController';
import { index as endpointsRoute } from '@/actions/App/Http/Controllers/Webhooks/WebhookEndpointController';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';

type DeliveryRow = {
    id: number;
    webhook_endpoint_id: number;
    event: string;
    event_id: string;
    is_test: boolean;
    status: 'pending' | 'retrying' | 'delivered' | 'refused' | 'failed';
    attempts: number;
    response_status: number | null;
    error: string | null;
    delivered_at: string | null;
    created_at: string;
};

type Props = {
    property: { code: string };
    deliveries: {
        data: DeliveryRow[];
        current_page: number;
        last_page: number;
    };
};

export default function SettingsWebhooksDeliveries({
    property,
    deliveries,
}: Props) {
    const columns: ColumnDef<DeliveryRow>[] = [
        {
            accessorKey: 'event',
            header: 'Event',
            cell: ({ row: { original: d } }) => (
                <div className="space-y-0.5">
                    <p className="font-mono text-xs font-medium">
                        {d.event}
                        {d.is_test && (
                            <span className="ml-1.5 font-sans text-muted-foreground">
                                (test)
                            </span>
                        )}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        <DateText value={d.created_at} />
                    </p>
                </div>
            ),
        },
        {
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row: { original: d } }) => (
                <div className="flex items-center gap-2">
                    <StatusBadge
                        tone={
                            d.status === 'delivered'
                                ? 'success'
                                : d.status === 'failed' ||
                                    d.status === 'refused'
                                  ? 'danger'
                                  : 'neutral'
                        }
                    >
                        <span className="capitalize">{d.status}</span>
                    </StatusBadge>
                    {d.response_status && (
                        <span className="font-mono text-xs text-muted-foreground">
                            HTTP {d.response_status}
                        </span>
                    )}
                </div>
            ),
        },
        {
            accessorKey: 'attempts',
            header: 'Attempts',
        },
        {
            id: 'actions',
            header: () => <span className="block text-right">Actions</span>,
            cell: ({ row: { original: d } }) => (
                <div className="flex justify-end">
                    <Button asChild size="sm" variant="outline">
                        <Link
                            href={deliveryRoute.url({
                                property: property.code,
                                delivery: String(d.id),
                            })}
                        >
                            Details
                        </Link>
                    </Button>
                </div>
            ),
        },
    ];

    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Webhook deliveries" />
            <PropertySettingsNav />
            <PageHeader
                title="Webhook deliveries"
                description="Inspect recent webhook delivery attempts and retry failed events."
            />
            <div className="flex flex-wrap gap-1.5">
                <Link
                    href={endpointsRoute.url(property.code)}
                    className="rounded-md border border-border bg-background px-3 py-1.5 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground"
                >
                    Endpoints
                </Link>
                <Link
                    href={deliveriesRoute.url(property.code)}
                    aria-current="page"
                    className="rounded-md border border-primary bg-primary px-3 py-1.5 text-sm font-medium text-primary-foreground"
                >
                    Deliveries
                </Link>
            </div>
            <DataTable
                label="Webhook deliveries"
                data={deliveries.data}
                columns={columns}
                getRowId={(row) => String(row.id)}
                server={{
                    route: (options) => deliveriesRoute(property.code, options),
                    pagination: deliveries,
                }}
                empty={<EmptyState title="No webhook deliveries yet" />}
            />
        </div>
    );
}
