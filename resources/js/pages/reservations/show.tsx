import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { index } from '@/actions/App/Http/Controllers/Reservations/ReservationListController';
import { DateText } from '@/components/app/date-text';
import { Can } from '@/components/app/can';
import { show as account } from '@/routes/finance/city-ledger/companies';
import { PageHeader } from '@/components/app/page-header';
import { PackageStay } from '@/features/reservations/package-actions';
import { ReservationNav } from '@/components/app/reservation-nav';
import { Button } from '@/components/ui/button';
import { useDetailAccess } from '@/features/reservations/detail-access';
import { DetailBooking } from '@/features/reservations/detail-booking';
import { DetailDocuments } from '@/features/reservations/detail-documents';
import { DetailGuests } from '@/features/reservations/detail-guests';
import { DetailMoney } from '@/features/reservations/detail-money';
import { DetailUnits } from '@/features/reservations/detail-units';
import { ReservationStatus } from '@/features/reservations/reservation-status';

export default function Show(
    page: App.Data.Reservations.ReservationPageData & {
        packageStay: boolean;
        mealEntitlements: {
            date: string;
            mealPeriodId: number;
            mealPeriodName: string;
            guests: number;
        }[];
    },
) {
    const detail = useDetailAccess(page);
    if (!detail) return null;
    const { staySummary: stay, reference, booker, activities } = page;
    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 grid-cols-1 gap-5 px-4 py-6 wrap-anywhere sm:p-8">
            <Head title={reference} />
            <PageHeader
                title={reference}
                description={
                    <>
                        {detail.guests && booker && <>{booker.name} · </>}Code{' '}
                        {page.shortCode}
                    </>
                }
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <Button size="sm" variant="outline" asChild>
                            <Link href={index(detail.params.property)}>
                                <ArrowLeft /> All reservations
                            </Link>
                        </Button>
                        {page.company && (
                            <Can permission="company.view">
                                <Button size="sm" variant="outline" asChild>
                                    <Link
                                        href={account([
                                            detail.params.property,
                                            page.company.id,
                                        ])}
                                    >
                                        Company account
                                    </Link>
                                </Button>
                            </Can>
                        )}
                        {detail.guests && <DetailDocuments detail={detail} />}
                    </div>
                }
            />
            <ReservationNav reservation={page.id} />
            {page.packageStay &&
                detail.manage &&
                stay.first_arrival &&
                page.status !== 'cancelled' && (
                    <PackageStay id={page.id} arrival={stay.first_arrival} />
                )}
            <div className="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-xl border bg-muted/40 p-4 text-sm">
                <ReservationStatus status={page.status} />
                {stay.first_arrival && (
                    <span className="font-medium">
                        <DateText value={stay.first_arrival} />
                        {stay.last_departure &&
                            stay.first_arrival !== stay.last_departure && (
                                <>
                                    {' '}
                                    – <DateText value={stay.last_departure} />
                                </>
                            )}
                    </span>
                )}
                <span>
                    {stay.unit_count} {stay.unit_count === 1 ? 'unit' : 'units'}{' '}
                    ·{' '}
                    {stay.stay_type === 'day_use'
                        ? 'Day use'
                        : stay.room_nights +
                          (stay.room_nights === 1
                              ? ' room night'
                              : ' room nights')}
                </span>
                {page.groupName && <span>{page.groupName}</span>}
            </div>
            <div className="grid min-w-0 grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,1fr)_21rem]">
                <div className="grid min-w-0 grid-cols-1 gap-6">
                    <DetailUnits detail={detail} />
                    {page.mealEntitlements.length > 0 && (
                        <details className="rounded-xl border bg-card p-4">
                            <summary className="cursor-pointer font-semibold">
                                Included meals
                            </summary>
                            {page.mealEntitlements.map((row) => (
                                <p
                                    key={row.date + '-' + row.mealPeriodId}
                                    className="mt-3 text-sm"
                                >
                                    <DateText value={row.date} /> ·{' '}
                                    {row.mealPeriodName} · {row.guests} guests
                                </p>
                            ))}
                        </details>
                    )}
                    <DetailGuests detail={detail} />
                </div>
                <aside className="grid min-w-0 grid-cols-1 gap-5">
                    <DetailMoney detail={detail} />
                    <DetailBooking detail={detail} />
                </aside>
            </div>
            <section className="grid min-w-0 gap-3 text-sm">
                <h2 className="text-lg font-semibold">Recent activity</h2>
                {activities.length === 0 ? (
                    <p className="text-muted-foreground">
                        No activity recorded.
                    </p>
                ) : (
                    <ol className="divide-y rounded-xl border px-4">
                        {activities.map((item) => (
                            <li
                                key={item.id}
                                className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-3"
                            >
                                <span>
                                    {item.description}{' '}
                                    {item.causerName && (
                                        <span className="text-muted-foreground">
                                            · {item.causerName}
                                        </span>
                                    )}
                                </span>
                                {item.createdAt && (
                                    <span className="text-muted-foreground">
                                        <DateText
                                            value={item.createdAt}
                                            timeZone={detail.propertyTimeZone}
                                        />
                                    </span>
                                )}
                            </li>
                        ))}
                    </ol>
                )}
            </section>
        </div>
    );
}
