import { SelectBox } from '@/components/app/select-box';
import { Link } from '@inertiajs/react';
import { format, parseISO } from 'date-fns';
import { ArrowUpRight, CalendarDays } from 'lucide-react';
import { useState } from 'react';
import { DateText } from '@/components/app/date-text';
import { MoneyText } from '@/components/app/money-text';
import { formatMoney } from '@/lib/format-money';
import { index as commissions } from '@/routes/admin/commissions';
import { index as vouchers } from '@/routes/admin/commissions/vouchers';

type RevenueMonth = {
    month: string;
    bookingEngine: string;
    channelManager: string;
    total: string;
};
export type CurrencyFinance = {
    currency: string;
    immediatePayable: string;
    payableOn: string;
    months: RevenueMonth[];
};

const sources = [
    { key: 'bookingEngine', label: 'Booking engine', color: 'bg-primary' },
    {
        key: 'channelManager',
        label: 'Channel manager',
        color: 'bg-[color-mix(in_oklab,var(--primary)_25%,var(--chart-2))]',
    },
] as const;

// Only scale chart geometry. All displayed amounts and totals come from the ledger.
function cents(amount: string) {
    return BigInt(amount.replace('.', ''));
}

function RevenueBars({
    months,
    currency,
    selected,
    select,
}: {
    months: RevenueMonth[];
    currency: string;
    selected: string;
    select: (month: string) => void;
}) {
    let high = 0n;
    let low = 0n;
    for (const month of months) {
        for (const { key } of sources) {
            const amount = cents(month[key]);
            if (amount > high) high = amount;
            if (amount < low) low = amount;
        }
    }
    if (high === low)
        return (
            <p className="grid min-h-24 place-items-center rounded-xl bg-muted/40 px-4 text-center text-sm text-muted-foreground">
                No commissions in the last six months.
            </p>
        );
    const scale = (n: bigint) =>
        `${Number((n * 10000n) / (high - low)) / 100}%`;
    const baseline = scale(-low);
    return (
        <div
            role="group"
            aria-label="Commission revenue by month"
            className="relative grid h-36 grid-cols-6 gap-1"
        >
            <div
                aria-hidden
                className="pointer-events-none absolute inset-x-0 top-3 bottom-8"
            >
                <div
                    className="absolute inset-x-0 border-t"
                    style={{ bottom: baseline }}
                />
            </div>
            {months.map((month) => {
                const date = parseISO(month.month);
                return (
                    <button
                        key={month.month}
                        type="button"
                        aria-pressed={selected === month.month}
                        onClick={() => select(month.month)}
                        aria-label={`${format(date, 'MMMM yyyy')}: ${formatMoney(month.total, currency, 2)}`}
                        className="relative min-w-0 cursor-pointer rounded-lg px-1 pt-3 pb-8 text-xs text-muted-foreground hover:bg-muted aria-pressed:bg-primary/[0.06] aria-pressed:font-semibold aria-pressed:text-primary"
                    >
                        <span className="flex h-full justify-center gap-1">
                            {sources.map(({ key, color }) => {
                                const value = cents(month[key]);
                                return (
                                    <span
                                        key={key}
                                        className="relative h-full w-1/3 max-w-5"
                                    >
                                        <span
                                            className={`absolute inset-x-0 ${value < 0n ? 'rounded-b' : 'rounded-t'} ${color}`}
                                            style={{
                                                bottom:
                                                    value < 0n
                                                        ? scale(value - low)
                                                        : baseline,
                                                height: scale(
                                                    value < 0n ? -value : value,
                                                ),
                                            }}
                                        />
                                    </span>
                                );
                            })}
                        </span>
                        <time
                            className="absolute inset-x-0 bottom-2"
                            dateTime={month.month}
                        >
                            {format(date, 'MMM')}
                        </time>
                    </button>
                );
            })}
        </div>
    );
}

export function DashboardFinance({
    currencies,
}: {
    currencies: CurrencyFinance[];
}) {
    const [code, setCode] = useState(currencies[0].currency);
    const [selected, select] = useState<string>();
    const card =
        currencies.find((item) => item.currency === code) ?? currencies[0];
    const { months, currency } = card;
    const current =
        months.find((m) => m.month === selected) ?? months[months.length - 1];
    return (
        <section className="overflow-hidden rounded-2xl border bg-card">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b px-5 py-3 @5xl:px-6">
                <h2 className="font-semibold tracking-tight">
                    Platform commissions
                </h2>
                {currencies.length > 1 ? (
                    <SelectBox
                        aria-label="Commission and payout currency"
                        className="rounded-lg border bg-background px-2 py-1 text-sm font-medium"
                        value={currency}
                        onChange={(event) => setCode(event.target.value)}
                    >
                        {currencies.map((c) => (
                            <option key={c.currency}>{c.currency}</option>
                        ))}
                    </SelectBox>
                ) : (
                    <span className="text-xs text-muted-foreground">
                        {currency}
                    </span>
                )}
            </div>
            <div className="grid min-w-0 divide-y @3xl:grid-cols-[minmax(0,1.4fr)_minmax(21rem,1fr)] @3xl:divide-x @3xl:divide-y-0">
                <div className="@container min-w-0 p-5 @5xl:p-6">
                    <div className="grid items-center gap-5 @xl:grid-cols-[auto_minmax(0,1fr)]">
                        <div
                            aria-live="polite"
                            aria-atomic="true"
                            className="space-y-3"
                        >
                            <div>
                                <Link
                                    href={commissions({
                                        query: {
                                            'filter[date]': `${current.month}-01`,
                                        },
                                    })}
                                    className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                                >
                                    Revenue ·{' '}
                                    {format(
                                        parseISO(current.month),
                                        'MMM yyyy',
                                    )}{' '}
                                    <ArrowUpRight className="size-3.5" />
                                </Link>
                                <p className="text-xl font-semibold tracking-tight">
                                    <MoneyText
                                        amount={current.total}
                                        currency={currency}
                                        decimals={2}
                                    />
                                </p>
                            </div>
                            <dl className="grid gap-2 text-xs">
                                {sources.map(({ label, key, color }) => (
                                    <div
                                        key={key}
                                        className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1"
                                    >
                                        <dt className="flex items-center gap-1.5 text-muted-foreground">
                                            <span
                                                className={`size-2 rounded-sm ${color}`}
                                            />
                                            {label}
                                        </dt>
                                        <dd className="font-medium">
                                            <MoneyText
                                                amount={current[key]}
                                                currency={currency}
                                                decimals={2}
                                            />
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </div>
                        <RevenueBars
                            months={months}
                            currency={currency}
                            selected={current.month}
                            select={select}
                        />
                    </div>
                </div>
                <div className="flex flex-col items-start justify-center gap-3 bg-primary/[0.035] p-5 @5xl:p-6">
                    <div className="flex items-center gap-2 text-sm font-medium">
                        <CalendarDays className="size-4 text-primary" />
                        Next payout
                    </div>
                    <div>
                        <p className="text-2xl font-semibold tracking-tight">
                            <MoneyText
                                amount={card.immediatePayable}
                                currency={currency}
                                decimals={2}
                            />
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Payout date · <DateText value={card.payableOn} />
                        </p>
                    </div>
                    <Link
                        href={vouchers()}
                        className="inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline"
                    >
                        Payout vouchers <ArrowUpRight className="size-4" />
                    </Link>
                </div>
            </div>
        </section>
    );
}
