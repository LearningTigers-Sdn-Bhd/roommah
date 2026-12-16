import { Head, Link, router, usePage } from '@inertiajs/react';
import { Plus, Upload } from 'lucide-react';
import { create as importReservations } from '@/actions/App/Http/Controllers/FrontDesk/ArrivalImportController';
import { create as createReservation } from '@/actions/App/Http/Controllers/Reservations/BookingFormController';
import { index } from '@/actions/App/Http/Controllers/Reservations/ReservationListController';
import { Can } from '@/components/app/can';
import { PackageSale } from '@/features/reservations/package-sale';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { ListFilters } from '@/features/reservations/list-filters';
import { ListTable } from '@/features/reservations/list-table';
import { usePermissions } from '@/hooks/use-permissions';

export default function Reservations({
    items,
    pagination,
    filters,
    openView,
    views,
    bookingSources,
    statuses,
    businessDate,
    currency,
    canManageReservations,
    canViewGuests,
}: App.Data.Reservations.ReservationListPageData) {
    const {
        currentProperty,
        supportAccess,
        currencyDecimals,
        propertyFeatures,
    } = usePage().props;
    const { can } = usePermissions();
    if (
        !currentProperty ||
        currencyDecimals === null ||
        !can('reservations.view')
    )
        return null;
    const property = currentProperty.code;
    const tabs = views.some((view) => view.key === openView.key)
        ? views
        : [...views, openView];
    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Reservations" />
            <PageHeader
                title="Reservations"
                description={
                    canViewGuests
                        ? 'Search by reference, short code, group or booker details.'
                        : 'Search by reference, short code or group.'
                }
                actions={
                    canManageReservations &&
                    !supportAccess &&
                    currentProperty.status !== 'pending_approval' && (
                        <Can permission="reservations.manage">
                            <div className="flex flex-wrap gap-2">
                                <Button asChild variant="outline">
                                    <Link href={importReservations(property)}>
                                        <Upload />
                                        Import reservations
                                    </Link>
                                </Button>
                                <Button asChild>
                                    <Link href={createReservation(property)}>
                                        <Plus />
                                        New reservation
                                    </Link>
                                </Button>
                            </div>
                        </Can>
                    )
                }
            />
            {propertyFeatures?.packages &&
                canManageReservations &&
                canViewGuests &&
                !supportAccess &&
                currentProperty.status !== 'pending_approval' && (
                    <PackageSale code={property} />
                )}
            <Tabs
                className="min-w-0 gap-4"
                value={openView.key}
                activationMode="manual"
                onValueChange={(tab) =>
                    router.visit(
                        index(property, {
                            mergeQuery: { 'filter[tab]': tab, page: 1 },
                        }),
                        { preserveState: true, preserveScroll: true },
                    )
                }
            >
                <div className="overflow-x-auto">
                    <TabsList
                        aria-label="Reservation views"
                        className="group-data-[orientation=horizontal]/tabs:h-11"
                    >
                        {tabs.map((view) => (
                            <TabsTrigger key={view.key} value={view.key}>
                                {view.name}
                                <span className="rounded bg-background/70 px-1.5 text-xs tabular-nums">
                                    {view.count}
                                </span>
                            </TabsTrigger>
                        ))}
                    </TabsList>
                </div>
                <TabsContent value={openView.key} className="min-w-0 space-y-4">
                    <ListFilters
                        key={openView.key}
                        property={property}
                        filters={filters}
                        bookingSources={bookingSources}
                        statuses={statuses}
                        businessDate={businessDate}
                    />
                    <ListTable
                        property={property}
                        items={items}
                        pagination={pagination}
                        filters={filters}
                        currency={currency}
                        decimals={currencyDecimals}
                    />
                </TabsContent>
            </Tabs>
        </div>
    );
}
