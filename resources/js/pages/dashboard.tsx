import { Head } from '@inertiajs/react';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';

// Staff with a property are redirected to it, so this page only has the empty state.
export default function Dashboard() {
    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Dashboard" />
            <PageHeader title="Dashboard" />
            <EmptyState
                title="No properties yet"
                description="Ask the property owner to invite you to their team."
            />
        </div>
    );
}
