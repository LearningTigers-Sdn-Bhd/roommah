import { Head, usePage } from '@inertiajs/react';
import { Can } from '@/components/app/can';
import { PageHeader } from '@/components/app/page-header';
import {
    GuestFilters,
    type GuestFilterProps,
} from '@/features/guests/guest-filters';
import {
    GuestTable,
    type GuestTableProps,
} from '@/features/guests/guest-table';

type Props = GuestFilterProps & GuestTableProps;

export default function Index({
    guests,
    sort,
    filters,
    statuses,
    tags,
    contactOptions,
}: Props) {
    const { currentProperty } = usePage().props;
    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Guests" />
            <PageHeader
                title="Guests"
                description="Search by name, email or phone. Select a guest to view their profile."
            />
            {currentProperty && (
                <Can permission="guests.view">
                    <div className="min-w-0 space-y-4">
                        <GuestFilters
                            property={currentProperty.code}
                            filters={filters}
                            statuses={statuses}
                            tags={tags}
                            contactOptions={contactOptions}
                        />
                        <GuestTable
                            property={currentProperty.code}
                            guests={guests}
                            sort={sort}
                            filters={filters}
                        />
                    </div>
                </Can>
            )}
        </div>
    );
}
