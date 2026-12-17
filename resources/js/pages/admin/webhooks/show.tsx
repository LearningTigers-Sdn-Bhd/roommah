import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    CircleAlert,
    CircleCheck,
    Clock,
    Ellipsis,
    KeyRound,
    Pencil,
    Send,
    Trash2,
    TriangleAlert,
} from 'lucide-react';
import { useState } from 'react';
import { DateText } from '@/components/app/date-text';
import { Stat, StatStrip } from '@/components/app/stat-strip';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { WebhookDeliveries } from '@/features/admin/webhook-deliveries';
import type { DeliveriesProps } from '@/features/admin/webhook-deliveries';
import {
    DeleteEndpointDialog,
    EndpointSwitch,
    endpointWarning,
} from '@/features/admin/webhook-endpoint';
import type { Endpoint } from '@/features/admin/webhook-endpoint';
import { WebhookEndpointDialog } from '@/features/admin/webhook-endpoint-dialog';
import { WebhookSecretDialog } from '@/features/admin/webhook-secret-dialog';
import { index, rotateSecret, show, test } from '@/routes/admin/webhooks';

type Option = { value: string; label: string };
type Props = DeliveriesProps & {
    endpoint: Endpoint;
    stats: { sent: number; failed: number; lastDeliveredAt: string | null };
    filters: { status: string | null; event: string | null };
    allProperties: Option[];
    events: Option[];
};

const statuses = ['pending', 'retrying', 'delivered', 'refused', 'failed'].map(
    (value) => ({ value, label: value[0].toUpperCase() + value.slice(1) }),
);

export default function WebhookShow(props: Props) {
    const { endpoint, stats, events, allProperties } = props;
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);
    const [editing, setEditing] = useState(false);
    const [rotating, setRotating] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const warning = endpointWarning(endpoint);
    const heard = events.filter((event) =>
        endpoint.events.includes(event.value),
    );

    return (
        <div className="@container grid min-w-0 grid-cols-1 gap-3 py-4">
            <Head title={endpoint.name} />
            <Link
                href={index()}
                className="flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft className="size-4" />
                All endpoints
            </Link>
            <header className="flex flex-wrap items-center justify-between gap-3">
                <div className="min-w-0">
                    <h1 className="text-[22px] font-semibold tracking-tight">
                        {endpoint.name}
                    </h1>
                    <p className="text-[13px] wrap-anywhere text-muted-foreground">
                        {endpoint.url} · {endpoint.propertyName} ·{' '}
                        {endpoint.events.length}{' '}
                        {endpoint.events.length === 1 ? 'event' : 'events'}
                    </p>
                </div>
                {!locked && (
                    <div className="flex flex-wrap items-center gap-2">
                        <EndpointSwitch endpoint={endpoint} locked={locked} />
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button variant="outline">
                                    <Send />
                                    Send test event
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                {heard.map((event) => (
                                    <DropdownMenuItem
                                        key={event.value}
                                        onSelect={() =>
                                            router.post(
                                                test.url(endpoint.id),
                                                { event: event.value },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {event.label}
                                    </DropdownMenuItem>
                                ))}
                            </DropdownMenuContent>
                        </DropdownMenu>
                        <Button
                            variant="outline"
                            onClick={() => setEditing(true)}
                        >
                            <Pencil />
                            Edit
                        </Button>
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    variant="outline"
                                    size="icon"
                                    aria-label={`More actions for ${endpoint.name}`}
                                >
                                    <Ellipsis />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem
                                    onSelect={() => setRotating(true)}
                                >
                                    <KeyRound />
                                    Rotate secret
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    variant="destructive"
                                    onSelect={() => setDeleting(true)}
                                >
                                    <Trash2 />
                                    Delete
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                )}
            </header>
            {warning && (
                <p className="flex items-center gap-2 text-sm text-amber-700 dark:text-amber-300">
                    <TriangleAlert aria-hidden className="size-4" />
                    {warning}
                </p>
            )}
            <StatStrip label="Deliveries">
                <Stat label="Sent" note="Last 24 hours" icon={CircleCheck}>
                    {stats.sent}
                </Stat>
                <Stat label="Failed" note="Last 24 hours" icon={CircleAlert}>
                    {stats.failed}
                </Stat>
                <Stat label="Last success" icon={Clock}>
                    {stats.lastDeliveredAt ? (
                        <DateText value={stats.lastDeliveredAt} />
                    ) : (
                        '—'
                    )}
                </Stat>
            </StatStrip>
            <WebhookDeliveries
                {...props}
                route={(options) => show(endpoint.id, options)}
                statuses={statuses}
                events={events}
            />
            <AlertDialog open={rotating} onOpenChange={setRotating}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Replace the secret for {endpoint.name}?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            The current secret stops working at once. Update the
                            receiving system with the new one.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            variant="destructive"
                            onClick={() =>
                                router.post(
                                    rotateSecret.url(endpoint.id),
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Replace secret
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
            {editing && (
                <WebhookEndpointDialog
                    endpoint={endpoint}
                    properties={allProperties}
                    events={events}
                    onClose={() => setEditing(false)}
                />
            )}
            <DeleteEndpointDialog
                endpoint={deleting ? endpoint : null}
                onClose={() => setDeleting(false)}
            />
            <WebhookSecretDialog />
        </div>
    );
}
