import { List, Webhook } from 'lucide-react';
import type { ReactNode } from 'react';
import { SectionTabs } from '@/components/app/section-tabs';
import { deliveries, index } from '@/routes/admin/webhooks';

const descriptions = {
    endpoints: "Every property's endpoints. A signing secret is shown once.",
    deliveries: 'Every event sent to every endpoint in the last 30 days.',
};

export function WebhooksHeader({
    active,
    action,
}: {
    active: keyof typeof descriptions;
    action?: ReactNode;
}) {
    return (
        <>
            <header className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-[22px] font-semibold tracking-tight">
                        Webhooks
                    </h1>
                    <p className="text-[13px] text-muted-foreground">
                        {descriptions[active]}
                    </p>
                </div>
                {action}
            </header>
            <SectionTabs
                label="Webhook views"
                items={[
                    {
                        label: 'Endpoints',
                        icon: Webhook,
                        href: index(),
                        active: active === 'endpoints',
                    },
                    {
                        label: 'Deliveries',
                        icon: List,
                        href: deliveries(),
                        active: active === 'deliveries',
                    },
                ]}
            />
        </>
    );
}
