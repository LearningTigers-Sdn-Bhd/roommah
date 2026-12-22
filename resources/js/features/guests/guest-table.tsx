import { Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { SearchX, Users } from 'lucide-react';
import type { ReactNode } from 'react';
import { CountryFlag } from '@/components/app/country-flag';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { PropertyMoney } from '@/components/app/property-money';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { ColumnsMenu, useColumns } from '@/features/guests/guest-columns';
import { GuestBadges } from '@/features/guests/guest-badges';
import { GuestRowActions } from '@/features/guests/guest-row-actions';
import { index, show } from '@/routes/guests';

type Guest = App.Data.Guests.GuestRowData;

export type GuestTableProps = {
    guests: Spatie.LaravelData.PaginatedDataCollection<number, Guest>;
    sort: string;
    search: string;
    showStays: boolean;
};

const labels: Record<string, string> = {
    phone: 'Phone',
    email: 'Email',
    nationality: 'Nationality',
    last_visit: 'Last visit',
    stays: 'Stays',
    spend: 'Spend',
    created_at: 'Added',
};

const keyOf = (column: ColumnDef<Guest>) =>
    column.id ?? ('accessorKey' in column ? String(column.accessorKey) : '');

const missing = (label: string) => (
    <span className="text-amber-700 dark:text-amber-400">{label}</span>
);

export function GuestTable({
    property,
    guests,
    sort,
    search,
    showStays,
    selected,
    onSelect,
    selectable,
    filtered,
    filters,
    emptyAction,
}: GuestTableProps & {
    property: string;
    selected: number[];
    onSelect: (ids: number[]) => void;
    selectable: boolean;
    filtered: boolean;
    filters: ReactNode;
    emptyAction: ReactNode;
}) {
    const { hidden, toggle } = useColumns();
    const pageIds = guests.data.map((guest) => guest.id);
    const all =
        pageIds.length > 0 && pageIds.every((id) => selected.includes(id));

    const columns: ColumnDef<Guest>[] = [
        {
            id: 'select',
            header: () => (
                <Checkbox
                    aria-label="Select all guests on this page"
                    checked={
                        all
                            ? true
                            : selected.length > 0
                              ? 'indeterminate'
                              : false
                    }
                    onCheckedChange={() => onSelect(all ? [] : pageIds)}
                />
            ),
            cell: ({ row: { original: guest } }) => (
                <Checkbox
                    aria-label={'Select ' + guest.fullName}
                    checked={selected.includes(guest.id)}
                    onCheckedChange={(checked) =>
                        onSelect(
                            checked
                                ? [...selected, guest.id]
                                : selected.filter((id) => id !== guest.id),
                        )
                    }
                />
            ),
        },
        {
            id: 'full_name',
            header: 'Guest',
            enableSorting: true,
            cell: ({ row: { original: guest } }) => (
                <div className="max-w-72 min-w-44 space-y-1 wrap-anywhere whitespace-normal">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <Link
                            href={show({ property, guest: guest.id })}
                            className="rounded-sm font-medium hover:underline focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            {guest.fullName}
                        </Link>
                        <GuestBadges
                            {...guest}
                            isReturning={guest.stays >= 2}
                        />
                    </div>
                    {guest.tags.length > 0 && (
                        <p className="text-xs text-muted-foreground">
                            {guest.tags.join(' · ')}
                        </p>
                    )}
                </div>
            ),
        },
        {
            accessorKey: 'phone',
            header: 'Phone',
            enableSorting: true,
            cell: ({ row: { original: guest } }) =>
                guest.isAnonymized ? '—' : guest.phone || missing('No phone'),
        },
        {
            accessorKey: 'email',
            header: 'Email',
            enableSorting: true,
            cell: ({ row: { original: guest } }) => (
                <span className="block max-w-64 min-w-52 wrap-anywhere whitespace-normal">
                    {guest.isAnonymized
                        ? '—'
                        : guest.email || missing('No email')}
                </span>
            ),
        },
        {
            id: 'nationality',
            header: 'Nationality',
            enableSorting: true,
            cell: ({ row: { original: guest } }) =>
                guest.nationalityName ? (
                    <span className="flex items-center gap-2">
                        <CountryFlag code={guest.nationalityCode} />
                        {guest.nationalityName}
                    </span>
                ) : (
                    '—'
                ),
        },
        ...(showStays
            ? ([
                  {
                      id: 'last_visit',
                      header: 'Last visit',
                      enableSorting: true,
                      cell: ({ row: { original: guest } }) => (
                          <div>
                              {guest.inHouse ? (
                                  'In house now'
                              ) : guest.lastVisit ? (
                                  <DateText value={guest.lastVisit} />
                              ) : (
                                  '—'
                              )}
                              {guest.source && (
                                  <p className="text-xs text-muted-foreground">
                                      {guest.source}
                                  </p>
                              )}
                          </div>
                      ),
                  },
                  {
                      id: 'stays',
                      header: 'Stays',
                      enableSorting: true,
                      cell: ({ row }) => row.original.stays,
                  },
                  {
                      id: 'spend',
                      header: 'Spend',
                      enableSorting: true,
                      cell: ({ row }) => (
                          <PropertyMoney amount={row.original.spend} />
                      ),
                  },
              ] satisfies ColumnDef<Guest>[])
            : []),
        {
            id: 'created_at',
            header: 'Added',
            enableSorting: true,
            cell: ({ row }) => <DateText value={row.original.createdAt} />,
        },
        {
            id: 'actions',
            header: () => <span className="block text-right">Actions</span>,
            cell: ({ row }) => (
                <GuestRowActions property={property} guest={row.original} />
            ),
        },
    ];

    return (
        <DataTable
            label="guests"
            data={guests.data}
            columns={columns.filter(
                (column) =>
                    (selectable || column.id !== 'select') &&
                    !hidden.includes(keyOf(column)),
            )}
            getRowId={(row) => String(row.id)}
            server={{
                route: (options) => index(property, options),
                searchKey: 'filter[search]',
                liveSearch: true,
                search,
                sort,
                filters: (
                    <>
                        {filters}
                        <ColumnsMenu
                            keys={columns
                                .map(keyOf)
                                .filter((key) => key in labels)}
                            labels={labels}
                            hidden={hidden}
                            onToggle={toggle}
                        />
                    </>
                ),
                pagination: guests.meta,
                paginationSummary: (
                    <span className="text-muted-foreground">
                        {guests.meta.total}{' '}
                        {guests.meta.total === 1 ? 'guest' : 'guests'}
                    </span>
                ),
            }}
            empty={
                filtered ? (
                    <EmptyState
                        icon={SearchX}
                        title="No matching guests"
                        description="Try a different search or clear the filters."
                    >
                        <Button asChild variant="outline">
                            <Link href={index(property)}>Reset filters</Link>
                        </Button>
                    </EmptyState>
                ) : (
                    <EmptyState
                        icon={Users}
                        title="No guests yet"
                        description="Guests are added here or while you take a booking."
                    >
                        {emptyAction}
                    </EmptyState>
                )
            }
        />
    );
}
