import { Link, useForm } from '@inertiajs/react';
import { index } from '@/actions/App/Http/Controllers/Reservations/ReservationListController';
import { DatePicker } from '@/components/app/date-picker';
import { DateRangePicker } from '@/components/app/date-range-picker';
import { DateText } from '@/components/app/date-text';
import { EnumSelect } from '@/components/app/enum-select';
import { FilterBar } from '@/components/app/filter-bar';
import { Button } from '@/components/ui/button';
import type { QueryParams } from '@/wayfinder';

type Props = Pick<
    App.Data.Reservations.ReservationListPageData,
    'filters' | 'businessDate' | 'statuses' | 'bookingSources'
> & { property: string };

export function ListFilters({
    filters,
    businessDate,
    statuses,
    bookingSources,
    property,
}: Props) {
    const movement =
        filters.rule === 'arrivals' || filters.rule === 'departures';
    const initialStatus = filters.status ?? 'any';
    const initialSource = String(filters.bookingSourceId ?? 'any');
    const { data, setData, submit, transform } = useForm({
        status: String(initialStatus),
        source: initialSource,
        everyone: filters.showsEveryone,
        from: filters.from,
        to: filters.to,
    });
    function search(value: string) {
        // Merge individual keys so untouched filters still follow each saved view's defaults.
        const mergeQuery: QueryParams = { 'filter[search]': value || null };
        if (data.status !== initialStatus)
            mergeQuery['filter[status]'] = data.status;
        if (data.source !== initialSource)
            mergeQuery['filter[source]'] = data.source;
        if (data.everyone !== filters.showsEveryone)
            mergeQuery['filter[movement]'] = data.everyone ? 'all' : 'todo';
        if (movement) {
            if (data.from !== filters.from)
                mergeQuery['filter[day]'] = data.from;
        } else if (data.from !== filters.from || data.to !== filters.to) {
            mergeQuery['filter[stay]'] =
                data.from || data.to
                    ? `${data.from ?? ''}_${data.to ?? ''}`
                    : 'all';
        }
        transform(() => ({ page: 1 }));
        submit(index(property, { mergeQuery }), {
            preserveScroll: true,
            preserveState: false,
        });
    }
    return (
        <FilterBar
            label="Search reservations"
            search={filters.search ?? ''}
            onSearch={search}
        >
            <EnumSelect
                aria-label="Reservation status"
                className="max-w-full"
                value={data.status}
                options={[
                    {
                        value: 'any',
                        label:
                            filters.tab === 'diet'
                                ? 'Except cancelled'
                                : 'All statuses',
                    },
                    ...statuses,
                ]}
                onValueChange={(status) => setData('status', status)}
            />
            <EnumSelect
                aria-label="Booking source"
                className="max-w-full sm:max-w-56"
                value={data.source}
                options={[
                    { value: 'any', label: 'All sources' },
                    ...bookingSources.map((source) => ({
                        value: String(source.id),
                        label: source.name,
                    })),
                ]}
                onValueChange={(source) => setData('source', source)}
            />
            {movement ? (
                <>
                    <DatePicker
                        label={
                            filters.rule === 'arrivals'
                                ? 'Arrival date'
                                : 'Departure date'
                        }
                        businessDate={businessDate}
                        value={data.from}
                        onValueChange={(day) => setData('from', day)}
                    />
                    <EnumSelect
                        aria-label="Movement progress"
                        value={data.everyone ? 'all' : 'todo'}
                        options={[
                            { value: 'todo', label: 'To do' },
                            { value: 'all', label: 'Everyone' },
                        ]}
                        onValueChange={(next) =>
                            setData('everyone', next === 'all')
                        }
                    />
                </>
            ) : (
                <>
                    <DateRangePicker
                        label="Stay dates"
                        businessDate={businessDate}
                        value={
                            data.from ? { from: data.from, to: data.to } : null
                        }
                        onValueChange={(range) =>
                            setData({
                                ...data,
                                from: range?.from ?? null,
                                to: range?.to ?? null,
                            })
                        }
                    />
                    {data.from && !data.to && (
                        <span className="text-xs text-muted-foreground">
                            No end date
                        </span>
                    )}
                    {!data.from && data.to && (
                        <span className="text-sm">
                            Through <DateText value={data.to} />
                        </span>
                    )}
                </>
            )}
            <Button asChild variant="ghost">
                <Link
                    href={index(property, {
                        query: { filter: { tab: filters.tab } },
                    })}
                    preserveScroll
                >
                    Reset
                </Link>
            </Button>
        </FilterBar>
    );
}
