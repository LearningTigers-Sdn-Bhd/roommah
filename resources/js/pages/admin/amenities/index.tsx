import { Head } from '@inertiajs/react';
import { AmenityDirectory } from '@/features/admin/amenity-directory';
import type { Catalogue } from '@/features/admin/amenity-editor';

export default function Amenities(props: Catalogue) {
    return (
        <div className="@container grid min-w-0 grid-cols-1 gap-3 py-4">
            <Head title="Amenities" />
            <AmenityDirectory {...props} />
        </div>
    );
}
