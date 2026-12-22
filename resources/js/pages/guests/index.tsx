import { Head, usePage } from '@inertiajs/react';
import { Archive, Ban, Star, Users } from 'lucide-react';
import { useState } from 'react';
import { OfficeTabs } from '@/components/app/office-tabs';
import { PageHeader } from '@/components/app/page-header';
import { AddGuestDialog } from '@/features/guests/add-guest-dialog';
import { GuestBulkBar } from '@/features/guests/guest-bulk-bar';
import {
    GuestFilters,
    type GuestFilterProps,
} from '@/features/guests/guest-filters';
import {
    GuestTable,
    type GuestTableProps,
} from '@/features/guests/guest-table';
import { IdSearchDialog } from '@/features/guests/id-search-dialog';
import { index } from '@/routes/guests';

type Props = GuestFilterProps &
    Omit<GuestTableProps, 'search'> & {
        statusCounts: Record<string, number>;
        statuses: { value: string; label: string }[];
        countries: { value: string; label: string }[];
        canManage: boolean;
        canViewDocuments: boolean;
        bulkActions: {
            value: App.Enums.Guests.GuestBulkAction;
            label: string;
        }[];
        maxBulkGuests: number;
    };

const icons = { vip: Star, blacklisted: Ban, anonymized: Archive };

function listQuery(filters: Record<string, string>, sort: string) {
    return Object.fromEntries([
        ...Object.entries(filters)
            .filter(([, value]) => value)
            .map(([key, value]) => ['filter[' + key + ']', value]),
        ...(sort === 'full_name' ? [] : [['sort', sort]]),
    ]) as Record<string, string>;
}

export default function Index(props: Props) {
    const {
        guests,
        filters,
        statuses,
        statusCounts,
        countries,
        canManage,
        canViewDocuments,
        bulkActions,
        maxBulkGuests,
    } = props;
    const { currentProperty } = usePage().props;
    // A new page or filter drops the selection, so hidden rows are never changed.
    const scope = JSON.stringify([
        filters,
        props.sort,
        guests.meta.current_page,
    ]);
    const [selection, setSelection] = useState({
        scope,
        ids: [] as number[],
    });
    if (!currentProperty) return null;
    const property = currentProperty.code;
    const selected =
        selection.scope === scope
            ? selection.ids.filter((id) =>
                  guests.data.some((guest) => guest.id === id),
              )
            : [];
    const select = (ids: number[]) =>
        setSelection({ scope, ids: ids.slice(0, maxBulkGuests) });
    const add = canManage && (
        <AddGuestDialog property={property} countries={countries} />
    );
    const tabs = [{ value: '', label: 'All' }, ...statuses].map(
        ({ value, label }) => ({
            label,
            icon: icons[value as keyof typeof icons] ?? Users,
            count: statusCounts[value || 'all'],
            active: filters.status === value,
            preserveScroll: true,
            preserveState: true,
            href: index(property, {
                query: listQuery({ ...filters, status: value }, props.sort),
            }),
        }),
    );

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-4 px-4 py-6 sm:p-8">
            <Head title="Guests" />
            <PageHeader
                title="Guests"
                description="Find guest profiles, contact details and stay history."
                actions={
                    <div className="flex flex-wrap gap-2">
                        {canViewDocuments && (
                            <IdSearchDialog property={property} />
                        )}
                        {add}
                    </div>
                }
            />
            <OfficeTabs variant="segmented" label="Guest views" items={tabs} />
            <GuestTable
                property={property}
                {...props}
                filters={<GuestFilters property={property} {...props} />}
                search={filters.search}
                selected={selected}
                onSelect={select}
                selectable={
                    bulkActions.length > 0 && filters.status !== 'anonymized'
                }
                filtered={Object.values(filters).some(Boolean)}
                emptyAction={add}
            />
            <GuestBulkBar
                property={property}
                ids={selected}
                options={bulkActions}
                onClear={() => select([])}
                onDone={select}
            />
        </div>
    );
}
