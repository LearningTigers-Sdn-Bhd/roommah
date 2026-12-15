import { Deferred, Head } from '@inertiajs/react';
import { PageHeader } from '@/components/app/page-header';
import { Skeleton } from '@/components/ui/skeleton';
import {
    GroupPerformanceView,
    type GroupPerformancePayload,
} from '@/features/group/group-performance-view';
import { forecast as forecastRoute } from '@/routes/group';

type Props = {
    group: { id: number; name: string };
    filters: { from: string; to: string };
    forecast?: GroupPerformancePayload;
};

export default function GroupForecast({ group, filters, forecast }: Props) {
    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Forecast · ${group.name}`} />
            <PageHeader
                title={`Group forecast · ${group.name}`}
                description="Monthly occupancy and revenue forecast separated by currency."
            />
            <Deferred data="forecast" fallback={<Skeleton className="h-72" />}>
                <GroupPerformanceView
                    monthly
                    data={forecast}
                    filters={filters}
                    url={forecastRoute.url(group.id)}
                />
            </Deferred>
        </div>
    );
}
