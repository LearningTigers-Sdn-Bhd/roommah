import { SelectBox } from '@/components/app/select-box';
import { Form, Head, Link } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { index, test } from '@/routes/admin/webhooks';
import { update } from '@/routes/admin/webhooks/active';
import { retry } from '@/routes/admin/webhooks/deliveries';

type Endpoint = {
    id: number;
    name: string;
    url: string;
    isActive: boolean;
    disabledReason: string | null;
    failingSince: string | null;
    propertyCode: string;
    propertyName: string;
};
type Delivery = {
    id: number;
    event: string;
    isTest: boolean;
    status: 'pending' | 'retrying' | 'delivered' | 'refused' | 'failed';
    attempts: number;
    responseStatus: number | null;
    error: string | null;
    createdAt: string | null;
    endpointName: string;
    propertyCode: string;
    propertyName: string;
};
type Props = {
    endpoints: Endpoint[];
    deliveries: {
        data: Delivery[];
        next_page_url: string | null;
        prev_page_url: string | null;
        current_page: number;
        last_page: number;
        total: number;
    };
    filters: { status: string | null };
    statuses: { value: string; label: string }[];
};

export default function Webhooks({
    endpoints,
    deliveries,
    filters,
    statuses,
}: Props) {
    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title="Webhooks" />
            <PageHeader
                title="Webhooks"
                description="Every property's endpoints and deliveries. Property staff create endpoints and hold the secrets."
            />
            <section className="grid gap-3">
                <h2 className="text-lg font-semibold">Endpoints</h2>
                {!endpoints.length ? (
                    <EmptyState
                        title="No webhook endpoints yet"
                        description="A property adds one under Settings, Webhooks."
                    />
                ) : (
                    <div className="divide-y rounded-xl border">
                        {endpoints.map((e) => (
                            <div
                                className="flex flex-wrap items-center justify-between gap-3 p-4 text-sm"
                                key={e.id}
                            >
                                <div className="min-w-0 wrap-anywhere">
                                    <strong>{e.name}</strong>
                                    <p className="text-muted-foreground">
                                        {e.propertyName} · {e.propertyCode} ·{' '}
                                        {e.url}
                                    </p>
                                    {e.disabledReason && (
                                        <p className="text-amber-700 dark:text-amber-300">
                                            {e.disabledReason}
                                        </p>
                                    )}
                                </div>
                                <StatusBadge
                                    tone={e.isActive ? 'success' : 'neutral'}
                                >
                                    {e.isActive ? 'On' : 'Off'}
                                </StatusBadge>
                                <div className="flex gap-2">
                                    <Form action={update(e.id)}>
                                        <input
                                            type="hidden"
                                            name="is_active"
                                            value={e.isActive ? '0' : '1'}
                                        />
                                        <Button size="sm" variant="outline">
                                            {e.isActive
                                                ? 'Turn off'
                                                : 'Turn on'}
                                        </Button>
                                    </Form>
                                    {e.isActive && (
                                        <Form action={test(e.id)}>
                                            <Button size="sm" variant="outline">
                                                Send test
                                            </Button>
                                        </Form>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </section>
            <section className="grid gap-3">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="text-lg font-semibold">Deliveries</h2>
                    <Form action={index()} className="flex items-center gap-2">
                        <SelectBox
                            className="rounded-md border bg-background p-2 text-sm"
                            name="status"
                            aria-label="Delivery status"
                            defaultValue={filters.status ?? ''}
                        >
                            <option value="">All statuses</option>
                            {statuses.map((s) => (
                                <option value={s.value} key={s.value}>
                                    {s.label}
                                </option>
                            ))}
                        </SelectBox>
                        <Button variant="outline">Filter</Button>
                    </Form>
                </div>
                {!deliveries.data.length ? (
                    <EmptyState title="No deliveries found" />
                ) : (
                    <div className="divide-y rounded-xl border">
                        {deliveries.data.map((d) => (
                            <div
                                className="flex flex-wrap items-center justify-between gap-3 p-4 text-sm"
                                key={d.id}
                            >
                                <div className="min-w-0 wrap-anywhere">
                                    <strong>
                                        {d.event}
                                        {d.isTest && ' (test)'}
                                    </strong>
                                    <p className="text-muted-foreground">
                                        {d.propertyName} · {d.endpointName} ·{' '}
                                        {d.attempts}{' '}
                                        {d.attempts === 1
                                            ? 'attempt'
                                            : 'attempts'}
                                        {d.responseStatus &&
                                            ` · HTTP ${d.responseStatus}`}
                                    </p>
                                    {d.error && (
                                        <p className="text-red-700 dark:text-red-300">
                                            {d.error}
                                        </p>
                                    )}
                                </div>
                                {d.createdAt && (
                                    <DateText value={d.createdAt} />
                                )}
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
                                    <span className="capitalize">
                                        {d.status}
                                    </span>
                                </StatusBadge>
                                {(d.status === 'failed' ||
                                    d.status === 'refused') && (
                                    <Form action={retry(d.id)}>
                                        <Button size="sm" variant="outline">
                                            Send again
                                        </Button>
                                    </Form>
                                )}
                            </div>
                        ))}
                    </div>
                )}
                <nav
                    aria-label="Delivery history"
                    className="flex flex-wrap justify-between gap-3 text-sm"
                >
                    {deliveries.prev_page_url && (
                        <Link
                            className="underline"
                            href={deliveries.prev_page_url}
                        >
                            Previous
                        </Link>
                    )}
                    <span>
                        Page {deliveries.current_page} of {deliveries.last_page}{' '}
                        · {deliveries.total} deliveries
                    </span>
                    {deliveries.next_page_url && (
                        <Link
                            className="underline"
                            href={deliveries.next_page_url}
                        >
                            Next
                        </Link>
                    )}
                </nav>
            </section>
        </div>
    );
}
