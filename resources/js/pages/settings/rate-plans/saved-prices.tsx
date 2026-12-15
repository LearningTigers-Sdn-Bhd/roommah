import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { savedPrices } from '@/actions/App/Http/Controllers/Rates/RateCalendarController';
import { index } from '@/actions/App/Http/Controllers/Rates/RatePlanController';
import { DateRangePicker } from '@/components/app/date-range-picker';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { RatePlanTabs } from '@/features/rates/rate-plan-tabs';
import type { RatePlanItem } from '@/features/rates/rate-plan-types';
import { usePermissions } from '@/hooks/use-permissions';

type Cell = {
    date: string;
    amount: string | null;
    stopSell: boolean;
};

type Props = {
    ratePlan: RatePlanItem;
    calendar: {
        from: string;
        to: string;
        dates: string[];
        roomTypes: {
            id: number;
            name: string;
            plans: { id: number; name: string; cells: Cell[] }[];
        }[];
    };
    currency: string;
    today: string;
};

export default function RatePlanSavedPrices({
    ratePlan,
    calendar,
    currency,
    today,
}: Props) {
    const { currentProperty, currencyDecimals } = usePage().props;
    const { can } = usePermissions();

    if (
        !currentProperty ||
        currencyDecimals === null ||
        !can('settings.manage')
    ) {
        return null;
    }

    const property = currentProperty.code;

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title={`Saved prices · ${ratePlan.name}`} />
            <PageHeader
                title={ratePlan.name}
                description="Read-only view of saved daily prices across room types."
                actions={
                    <Button asChild size="sm" variant="outline">
                        <Link href={index(property)}>
                            <ArrowLeft />
                            All rate plans
                        </Link>
                    </Button>
                }
            />
            <RatePlanTabs
                property={property}
                ratePlanId={ratePlan.id}
                usesChildPrices={ratePlan.usesChildPrices}
                isDayUse={ratePlan.pricingBasis === 'day_use'}
            />

            <div className="flex flex-wrap items-center gap-3">
                <DateRangePicker
                    label="Saved prices date range"
                    businessDate={today}
                    value={{ from: calendar.from, to: calendar.to }}
                    onValueChange={(range) => {
                        if (range?.from && range?.to) {
                            router.get(
                                savedPrices.url(
                                    { property, ratePlan: ratePlan.id },
                                    {
                                        query: {
                                            from: range.from,
                                            to: range.to,
                                        },
                                    },
                                ),
                                {},
                                { preserveState: true, preserveScroll: true },
                            );
                        }
                    }}
                />
            </div>

            {calendar.roomTypes.length === 0 ? (
                <EmptyState
                    title="No saved prices in this range"
                    description="Set prices on the Pricing tab or pick another date range."
                />
            ) : (
                <Card className="min-w-0 overflow-hidden p-0">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-xs">
                            <thead className="border-b bg-muted/50 text-muted-foreground">
                                <tr>
                                    <th className="sticky left-0 z-10 bg-muted px-3 py-2 font-medium">
                                        Room type
                                    </th>
                                    {calendar.dates.map((date) => (
                                        <th
                                            key={date}
                                            className="px-2.5 py-2 text-right font-medium whitespace-nowrap tabular-nums"
                                        >
                                            {date.slice(5)}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {calendar.roomTypes.map((rt) => {
                                    const cells = rt.plans[0]?.cells ?? [];
                                    return (
                                        <tr key={rt.id}>
                                            <th className="sticky left-0 z-10 bg-card px-3 py-2 font-medium whitespace-nowrap">
                                                {rt.name}
                                            </th>
                                            {cells.map((cell) => (
                                                <td
                                                    key={cell.date}
                                                    className={`px-2.5 py-2 text-right whitespace-nowrap tabular-nums ${cell.stopSell ? 'bg-destructive/10 text-destructive' : ''}`}
                                                >
                                                    {cell.amount !== null ? (
                                                        <MoneyText
                                                            amount={cell.amount}
                                                            currency={currency}
                                                            decimals={
                                                                currencyDecimals
                                                            }
                                                        />
                                                    ) : (
                                                        '—'
                                                    )}
                                                </td>
                                            ))}
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                </Card>
            )}
        </div>
    );
}
