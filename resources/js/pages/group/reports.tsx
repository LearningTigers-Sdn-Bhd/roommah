import { Deferred, Head } from '@inertiajs/react';
import { PageHeader } from '@/components/app/page-header';
import { Skeleton } from '@/components/ui/skeleton';
import {
    GroupPerformanceView,
    type GroupPerformancePayload,
} from '@/features/group/group-performance-view';
import { reports as reportsRoute } from '@/routes/group';

type Props = {
    group: { id: number; name: string };
    filters: { from: string; to: string };
    report?: GroupPerformancePayload;
};

export default function GroupReports({ group, filters, report }: Props) {
    return (
        <main className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Reports · ${group.name}`} />
            <PageHeader
                title={`Group reports · ${group.name}`}
                description="Cross-property performance comparison grouped by currency."
            />
            <Deferred data="report" fallback={<Skeleton className="h-72" />}>
                <GroupPerformanceView
                    data={report}
                    filters={filters}
                    url={reportsRoute.url(group.id)}
                />
            </Deferred>
        </main>
    );
}
