import { Head } from '@inertiajs/react';
import { WebhookDeliveries } from '@/features/admin/webhook-deliveries';
import type { DeliveriesProps } from '@/features/admin/webhook-deliveries';
import { WebhooksHeader } from '@/features/admin/webhooks-header';
import { deliveries as route } from '@/routes/admin/webhooks';

type Option = { value: string; label: string };
type Props = DeliveriesProps & {
    filters: {
        status: string | null;
        event: string | null;
        property: number | null;
        endpoint: number | null;
    };
    endpoints: Option[];
    events: Option[];
    statuses: Option[];
};

export default function Deliveries(props: Props) {
    return (
        <div className="@container grid min-w-0 grid-cols-1 gap-3 py-4">
            <Head title="Webhook deliveries" />
            <WebhooksHeader active="deliveries" />
            <WebhookDeliveries {...props} route={route} />
        </div>
    );
}
