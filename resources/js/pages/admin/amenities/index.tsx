import { Head } from '@inertiajs/react';
import { PageHeader } from '@/components/app/page-header';
import { AmenityDirectory } from '@/features/admin/amenity-directory';
import type { Catalogue } from '@/features/admin/amenity-editor';
export default function Amenities(props: Catalogue) {
    return (
        <main className="mx-auto grid w-full max-w-5xl min-w-0 gap-5 p-4 sm:p-8">
            <Head title="Amenities" />
            <PageHeader
                title="Amenities"
                description="Manage shared room and property amenities. Clear filters to change display order."
            />
            <AmenityDirectory {...props} />
        </main>
    );
}
