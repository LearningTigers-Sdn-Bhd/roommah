import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, RotateCcw } from 'lucide-react';
import {
    index as deliveriesRoute,
    retry,
} from '@/actions/App/Http/Controllers/Webhooks/WebhookDeliveryController';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { FormSection } from '@/components/app/form-section';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { useSetupAccess } from '@/hooks/use-setup-access';

type DeliveryDetail = {
    id: number;
    event: string;
    event_id: string;
    is_test: boolean;
    status: 'pending' | 'retrying' | 'delivered' | 'refused' | 'failed';
    attempts: number;
    response_status: number | null;
    error: string | null;
    delivered_at: string | null;
};

type AttemptRow = {
    attempt: number;
    response_status: number | null;
    error: string | null;
    duration_ms: number | null;
    attempted_at: string;
};

type Props = {
    delivery: DeliveryDetail;
    attempts: AttemptRow[];
};

export default function SettingsWebhooksDelivery({
    delivery,
    attempts,
}: Props) {
    const { propertyCode, editable } = useSetupAccess('settings.manage');
    const undelivered =
        delivery.status === 'failed' || delivery.status === 'refused';

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title={`Delivery #${delivery.id}`} />
            <PropertySettingsNav />
            <PageHeader
                title={`Webhook delivery #${delivery.id}`}
                description={`Event ${delivery.event} (${delivery.event_id})`}
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Button asChild size="sm" variant="outline">
                            <Link href={deliveriesRoute.url(propertyCode)}>
                                <ArrowLeft className="size-4" />
                                All deliveries
                            </Link>
                        </Button>
                        {editable && undelivered && (
                            <Button
                                type="button"
                                size="sm"
                                onClick={() =>
                                    router.post(
                                        retry.url({
                                            property: propertyCode,
                                            delivery: String(delivery.id),
                                        }),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <RotateCcw className="size-4" />
                                Retry delivery
                            </Button>
                        )}
                    </div>
                }
            />

            <FormSection title="Summary">
                <dl className="grid gap-3 text-sm sm:grid-cols-3">
                    <div>
                        <dt className="text-muted-foreground">Status</dt>
                        <dd className="mt-1">
                            <StatusBadge
                                tone={
                                    delivery.status === 'delivered'
                                        ? 'success'
                                        : undelivered
                                          ? 'danger'
                                          : 'neutral'
                                }
                            >
                                <span className="capitalize">
                                    {delivery.status}
                                </span>
                            </StatusBadge>
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">HTTP status</dt>
                        <dd className="mt-1 font-mono">
                            {delivery.response_status ?? '—'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Delivered at</dt>
                        <dd className="mt-1">
                            {delivery.delivered_at ? (
                                <DateText value={delivery.delivered_at} />
                            ) : (
                                '—'
                            )}
                        </dd>
                    </div>
                </dl>
                {delivery.error && (
                    <p className="mt-3 text-sm text-destructive">
                        {delivery.error}
                    </p>
                )}
            </FormSection>

            <FormSection title={`Attempts (${attempts.length})`}>
                {attempts.length === 0 ? (
                    <EmptyState title="No attempts recorded yet" />
                ) : (
                    <div className="divide-y rounded-md border text-sm">
                        {attempts.map((a) => (
                            <div
                                key={a.attempt}
                                className="flex flex-wrap items-center justify-between gap-3 p-3"
                            >
                                <div className="space-y-0.5">
                                    <p className="font-medium">
                                        Attempt #{a.attempt}
                                        {a.response_status !== null && (
                                            <span className="ml-2 font-mono text-xs text-muted-foreground">
                                                HTTP {a.response_status}
                                            </span>
                                        )}
                                        {a.duration_ms !== null && (
                                            <span className="ml-2 text-xs text-muted-foreground">
                                                ({a.duration_ms} ms)
                                            </span>
                                        )}
                                    </p>
                                    {a.error && (
                                        <p className="text-xs text-destructive">
                                            {a.error}
                                        </p>
                                    )}
                                </div>
                                <span className="text-xs text-muted-foreground">
                                    <DateText value={a.attempted_at} />
                                </span>
                            </div>
                        ))}
                    </div>
                )}
            </FormSection>
        </div>
    );
}
