import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { savedPrices } from '@/actions/App/Http/Controllers/Rates/RateCalendarController';
import { index } from '@/actions/App/Http/Controllers/Rates/RatePlanController';
import { RateCalendarNavigation } from '@/features/rates/rate-calendar-navigation';
import { EmptyState } from '@/components/app/empty-state';
import { useRef, useState } from 'react';
import { BedDouble } from 'lucide-react';
import {
    RateCalendarGrid,
    type RateRoom,
} from '@/features/rates/rate-calendar-grid';
import { FilterSelect } from '@/components/app/filter-select';
import { edit as editPricing } from '@/actions/App/Http/Controllers/Rates/RatePlanPricingController';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';

import { RatePlanTabs } from '@/features/rates/rate-plan-tabs';
import type { RatePlanItem } from '@/features/rates/rate-plan-types';
import { usePermissions } from '@/hooks/use-permissions';

type Props = {
    ratePlan: RatePlanItem;
    calendar: {
        from: string;
        to: string;
        dates: string[];
        roomTypes: RateRoom[];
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
    const [room, setRoom] = useState('');
    const todayHeader = useRef<HTMLTableCellElement>(null);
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
                <RateCalendarNavigation
                    key={calendar.from}
                    calendar={calendar}
                    today={today}
                    onToday={() =>
                        todayHeader.current?.scrollIntoView({
                            block: 'nearest',
                            inline: 'center',
                        })
                    }
                    onRange={(from, to) =>
                        router.get(
                            savedPrices.url(
                                { property, ratePlan: ratePlan.id },
                                { query: { from, to } },
                            ),
                            {},
                            { preserveState: true, preserveScroll: true },
                        )
                    }
                />
                <div className="w-full sm:ml-auto sm:w-48">
                    <FilterSelect
                        label="Room type"
                        icon={BedDouble}
                        value={room}
                        onChange={setRoom}
                    >
                        <option value="">All room types</option>
                        {calendar.roomTypes.map((rt) => (
                            <option key={rt.id} value={rt.id}>
                                {rt.name}
                            </option>
                        ))}
                    </FilterSelect>
                </div>
                {currentProperty.status !== 'pending_approval' && (
                    <Button asChild variant="outline">
                        <Link
                            href={editPricing({
                                property,
                                ratePlan: ratePlan.id,
                            })}
                        >
                            Edit pricing rules
                        </Link>
                    </Button>
                )}
            </div>

            {calendar.roomTypes.length === 0 ? (
                <EmptyState
                    title="No saved prices in this range"
                    description="Set prices on the Pricing tab or pick another date range."
                />
            ) : (
                <RateCalendarGrid
                    calendar={calendar}
                    rooms={calendar.roomTypes.filter(
                        (rt) => !room || String(rt.id) === room,
                    )}
                    room={room}
                    today={today}
                    currency={currency}
                    decimals={currencyDecimals}
                    todayHeader={todayHeader}
                />
            )}
        </div>
    );
}
