import { Head, router, usePage } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import {
    Banknote,
    Building2,
    Clock,
    Globe,
    Network,
    CalendarClock,
    HandCoins,
    Wallet,
    CalendarRange,
    Layers,
    LoaderCircle,
    ReceiptText,
    RotateCcw,
    Search,
    SearchX,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { FilterSelect } from '@/components/app/filter-select';
import InputError from '@/components/app/input-error';
import { MoneyText } from '@/components/app/money-text';
import { RowsSummary, sizeQuery } from '@/components/app/rows-summary';
import type { RowsPagination } from '@/components/app/rows-summary';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { CommissionsHeader } from '@/features/admin/commissions-header';
import { Stat, StatStrip } from '@/components/app/stat-strip';
import { index } from '@/routes/admin/commissions';

type Amounts = {
    currency: string;
    value: string;
    outstanding: string;
    commissions: { booking_engine: string; channel_manager: string };
};

type BookingRow = {
    reservationId: number;
    propertyId: number;
    propertyName: string;
    bookingReference: string;
    sourceName: string;
    bookedAt: string;
    checkIn: string | null;
    checkOut: string | null;
    guestName: string;
    amounts: Amounts;
};

type Card = {
    currency: string;
    cashLiability: string;
    immediatePayable: string;
    payableOn: string;
    owedToRoommah: string;
    propertiesOwing: number;
};

type Props = {
    bookings: RowsPagination & { data: BookingRow[] };
    bookingTotals: Amounts[];
    cards: Card[];
    properties: { value: string; label: string }[];
};

const money = (amount: string, currency: string) => (
    <MoneyText amount={amount} currency={currency} decimals={2} />
);
const amountColumn = (
    id: string,
    title: string,
    pick: (amounts: Amounts) => string,
): ColumnDef<BookingRow> => ({
    id,
    header: () => <span className="block text-right">{title}</span>,
    cell: ({ row: { original } }) => (
        <span className="block text-right tabular-nums">
            {money(pick(original.amounts), original.amounts.currency)}
        </span>
    ),
});

const columns: ColumnDef<BookingRow>[] = [
    {
        accessorKey: 'bookingReference',
        header: 'Reference',
        cell: ({ row }) => (
            <>
                <span className="font-medium">
                    {row.original.bookingReference}
                </span>
                <div className="text-xs text-muted-foreground">
                    {row.original.sourceName}
                </div>
            </>
        ),
    },
    {
        accessorKey: 'propertyName',
        header: 'Property',
        cell: ({ row }) => (
            <span className="block max-w-56 min-w-32 font-medium wrap-anywhere whitespace-normal">
                {row.original.propertyName}
            </span>
        ),
    },
    { accessorKey: 'guestName', header: 'Guest' },
    {
        id: 'stay',
        header: 'Stay',
        cell: ({ row: { original } }) => (
            <span>
                {original.checkIn ? <DateText value={original.checkIn} /> : '—'}{' '}
                →{' '}
                {original.checkOut ? (
                    <DateText value={original.checkOut} />
                ) : (
                    '—'
                )}
            </span>
        ),
    },
    amountColumn('value', 'Value', (a) => a.value),
    amountColumn(
        'booking_engine',
        'Booking engine',
        (a) => a.commissions.booking_engine,
    ),
    amountColumn(
        'channel_manager',
        'Channel manager',
        (a) => a.commissions.channel_manager,
    ),
    amountColumn('outstanding', 'Outstanding', (a) => a.outstanding),
];

const defaults = {
    period: 'month',
    date: '',
    service: '',
    property: '',
    search: '',
};
type Filters = typeof defaults;

/** The server's `filter[...]` query, without empty values. */
const toQuery = (filters: Filters) => ({
    filter: Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value.trim()),
    ),
});

export default function AdminCommissionsIndex({
    bookings,
    bookingTotals,
    cards,
    properties,
}: Props) {
    const { url, props } = usePage();
    const [draft, setDraft] = useState<Filters>(() => {
        const query = new URLSearchParams(url.split('?')[1]);
        return Object.fromEntries(
            Object.entries(defaults).map(([key, fallback]) => [
                key,
                query.get(`filter[${key}]`) || fallback,
            ]),
        ) as Filters;
    });
    const [busy, setBusy] = useState(false);
    const timer = useRef<number | undefined>(undefined);
    const filtered = Object.entries(defaults).some(
        ([key, value]) => draft[key as keyof Filters] !== value,
    );
    useEffect(() => () => window.clearTimeout(timer.current), []);

    const size = sizeQuery(bookings.per_page);
    function apply(next: Filters, delay = false, rows = size) {
        window.clearTimeout(timer.current);
        setDraft(next);
        const visit = () =>
            router.get(
                index.url({ query: { ...toQuery(next), ...rows } }),
                {},
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: delay,
                    onStart: () => setBusy(true),
                    onFinish: () => setBusy(false),
                },
            );
        if (delay) timer.current = window.setTimeout(visit, 300);
        else visit();
    }

    return (
        <div className="@container grid min-w-0 grid-cols-1 gap-3 py-4">
            <Head title="Commissions" />
            <CommissionsHeader active="bookings" />
            {cards.map((card) => (
                <StatStrip
                    key={card.currency}
                    label={`${card.currency} balances`}
                >
                    <Stat label="Cash liability" icon={Wallet}>
                        {money(card.cashLiability, card.currency)}
                    </Stat>
                    <Stat
                        label="Next payout"
                        icon={CalendarClock}
                        note={
                            <>
                                Due <DateText value={card.payableOn} />
                            </>
                        }
                    >
                        {money(card.immediatePayable, card.currency)}
                    </Stat>
                    <Stat label="Owed to Roommah" icon={HandCoins}>
                        {money(card.owedToRoommah, card.currency)}
                    </Stat>
                    <Stat label="Properties owing" icon={Building2}>
                        {card.propertiesOwing}
                    </Stat>
                </StatStrip>
            ))}
            <form
                role="search"
                className="grid grid-cols-2 items-center gap-2 @3xl:grid-cols-3 @6xl:grid-cols-[minmax(0,1fr)_repeat(4,max-content)]"
                onSubmit={(event) => {
                    event.preventDefault();
                    apply(draft);
                }}
            >
                <div className="relative col-span-2 min-w-0 @3xl:col-span-1">
                    {busy ? (
                        <LoaderCircle className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 animate-spin text-primary" />
                    ) : (
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    )}
                    <Input
                        type="search"
                        aria-label="Search booking or guest"
                        placeholder="Search by reference or guest"
                        maxLength={100}
                        className="h-9 rounded-lg pl-9 shadow-none"
                        value={draft.search}
                        onChange={(event) =>
                            apply(
                                { ...draft, search: event.target.value },
                                true,
                            )
                        }
                    />
                </div>
                <FilterSelect
                    label="Period"
                    icon={CalendarRange}
                    value={draft.period}
                    onChange={(period) => apply({ ...draft, period })}
                >
                    <option value="day">Day</option>
                    <option value="week">Week</option>
                    <option value="month">Month</option>
                    <option value="quarter">Quarter</option>
                    <option value="year">Year</option>
                </FilterSelect>
                <Input
                    type="date"
                    aria-label="Date inside the period"
                    className="h-9 rounded-lg shadow-none"
                    value={draft.date}
                    onChange={(event) =>
                        apply({ ...draft, date: event.target.value }, true)
                    }
                />
                <FilterSelect
                    label="Service"
                    icon={Layers}
                    value={draft.service}
                    onChange={(service) => apply({ ...draft, service })}
                >
                    <option value="">All services</option>
                    <option value="booking_engine">Booking engine</option>
                    <option value="channel_manager">Channel manager</option>
                </FilterSelect>
                <FilterSelect
                    label="Property"
                    icon={Building2}
                    value={draft.property}
                    onChange={(property) => apply({ ...draft, property })}
                >
                    <option value="">All properties</option>
                    {properties.map((p) => (
                        <option key={p.value} value={p.value}>
                            {p.label}
                        </option>
                    ))}
                </FilterSelect>
            </form>
            <InputError role="alert" message={Object.values(props.errors)[0]} />
            {filtered && (
                <button
                    type="button"
                    onClick={() => apply(defaults)}
                    className="inline-flex cursor-pointer items-center gap-1.5 justify-self-end text-[13px] font-medium text-primary hover:underline"
                >
                    <RotateCcw className="size-3.5" />
                    Reset filters
                </button>
            )}
            {bookingTotals.map((total) => (
                <StatStrip
                    key={total.currency}
                    label={`${total.currency} totals for these bookings`}
                >
                    <Stat
                        label="Booking value"
                        note="These bookings"
                        icon={Banknote}
                    >
                        {money(total.value, total.currency)}
                    </Stat>
                    <Stat label="Booking engine" note="Commission" icon={Globe}>
                        {money(
                            total.commissions.booking_engine,
                            total.currency,
                        )}
                    </Stat>
                    <Stat
                        label="Channel manager"
                        note="Commission"
                        icon={Network}
                    >
                        {money(
                            total.commissions.channel_manager,
                            total.currency,
                        )}
                    </Stat>
                    <Stat label="Outstanding" note="Still to pay" icon={Clock}>
                        {money(total.outstanding, total.currency)}
                    </Stat>
                </StatStrip>
            ))}
            <DataTable
                label="Commission bookings"
                columns={columns}
                data={bookings.data}
                getRowId={(row) => `${row.propertyId}-${row.reservationId}`}
                server={{
                    route: ({ mergeQuery }) => {
                        window.clearTimeout(timer.current);
                        return index({
                            query: {
                                ...toQuery(draft),
                                ...size,
                                ...mergeQuery,
                            },
                        });
                    },
                    pagination: bookings,
                    paginationSummary: bookings.total > 0 && (
                        <RowsSummary
                            pagination={bookings}
                            noun={['booking', 'bookings']}
                            onSizeChange={(per_page) =>
                                apply(draft, false, { per_page })
                            }
                        />
                    ),
                }}
                empty={
                    <EmptyState
                        icon={filtered ? SearchX : ReceiptText}
                        title="No commission bookings in this period"
                        description="Adjust the date range or filters to inspect other bookings."
                    >
                        {filtered && (
                            <Button
                                variant="outline"
                                onClick={() => apply(defaults)}
                            >
                                Reset filters
                            </Button>
                        )}
                    </EmptyState>
                }
            />
        </div>
    );
}
