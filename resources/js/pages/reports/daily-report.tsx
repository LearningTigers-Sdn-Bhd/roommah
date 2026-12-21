import { Link, usePage } from '@inertiajs/react';
import { OfficePage } from '@/components/app/office-page';
import { OfficeTabs } from '@/components/app/office-tabs';
import { PropertyMoney } from '@/components/app/property-money';
import { Button } from '@/components/ui/button';
import { ReportFilters } from '@/features/reports/report-filters';
import type { Tab } from '@/features/reports/types';
import { dailyReport, guestList, show } from '@/routes/reports';
type Props = {
    overview: {
        bookings: number;
        charges: string;
        adjustments: string;
        net: string;
        movements: number;
        collected: string;
        refunded: string;
        net_at_desk: string;
    };
    filters: { from: string; to: string };
    tabs: Tab[];
    reports: Record<string, Record<string, string>>;
};
const labels = {
    bookings: 'Bookings',
    charges: 'Charges',
    adjustments: 'Adjustments',
    net: 'Net revenue',
    movements: 'Movements',
    collected: 'Collected',
    refunded: 'Refunded',
    net_at_desk: 'Net at desk',
};
export default function DailyReport({
    overview,
    filters,
    tabs,
    reports,
}: Props) {
    const property = usePage().props.currentProperty!.code;
    return (
        <OfficePage
            title="Daily report"
            description="Posted revenue and cashier movements for the selected dates."
            actions={
                <Button asChild variant="outline">
                    <Link href={guestList(property)}>Guest list</Link>
                </Button>
            }
        >
            <OfficeTabs label="Daily reports" items={tabs} />
            <ReportFilters url={dailyReport.url(property)} filters={filters} />
            <dl className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                {(Object.keys(labels) as (keyof typeof labels)[]).map((key) => {
                    const value = overview[key];
                    return (
                        <div
                            key={key}
                            className="overflow-x-auto rounded-xl border bg-card p-4"
                        >
                            <dt className="text-sm text-muted-foreground">
                                {labels[key]}
                            </dt>
                            <dd className="mt-2 text-lg font-semibold">
                                {typeof value === 'number' ? (
                                    value
                                ) : (
                                    <PropertyMoney amount={value} />
                                )}
                            </dd>
                        </div>
                    );
                })}
            </dl>
            <h2 className="text-lg font-semibold">All reports</h2>
            <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                {Object.entries(reports).map(([category, list]) => (
                    <section
                        className="rounded-xl border bg-card p-4"
                        key={category}
                    >
                        <h3 className="mb-2 font-semibold">{category}</h3>
                        {Object.entries(list).map(([report, label]) => (
                            <Link
                                className="block rounded-md px-2 py-2 text-sm hover:bg-accent focus-visible:ring-2"
                                key={report}
                                href={show({ property, report })}
                            >
                                {label}
                            </Link>
                        ))}
                    </section>
                ))}
            </div>
        </OfficePage>
    );
}
