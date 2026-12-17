import { PropertyShell } from '@/features/admin/property-shell';
import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { Globe, Network, Settings2 } from 'lucide-react';
import { addDays, format, parseISO, startOfMonth, addMonths } from 'date-fns';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { rates as commissions } from '@/routes/admin/commissions';
import { DateText } from '@/components/app/date-text';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/app/date-picker';
import { formatDate, malaysiaToday } from '@/lib/format-date';

import { cancel, start, stop } from '@/routes/admin/properties/commissions';

type Period = {
    id: number;
    service: string;
    serviceLabel: string;
    startsOn: string;
    endsOn: string | null;
    hasStarted: boolean;
    createdBy: string | null;
};

type ServiceSummary = {
    service: string;
    label: string;
    rate: string | null;
    period: Period | null;
};

type Props = {
    property: { code: string; name: string };
    commissionServices: ServiceSummary[];
    commissionHistory: Period[];
};

type Change =
    | { kind: 'start'; service: ServiceSummary; minimum: string }
    | { kind: 'stop' | 'cancel'; period: Period };

function PeriodDialog({
    code,
    change,
    close,
}: {
    code: string;
    change: Change;
    close: () => void;
}) {
    const starting = change.kind === 'start';
    const cancelling = change.kind === 'cancel';
    const minimum = starting ? change.minimum : malaysiaToday();
    const field = starting ? 'starts_on' : 'ends_on';
    const form = useRefusableForm<Record<string, string>>(
        starting
            ? { service: change.service.service, starts_on: minimum }
            : cancelling
              ? {}
              : { ends_on: minimum },
    );
    const route = starting
        ? start(code)
        : (cancelling ? cancel : stop)({
              property: code,
              commissionPeriod: change.period.id,
          });
    const label = starting ? change.service.label : change.period.serviceLabel;
    const action = starting
        ? 'Start commission'
        : cancelling
          ? 'Cancel period'
          : 'Stop commission';
    const Icon =
        (starting ? change.service.service : change.period.service) ===
        'booking_engine'
            ? Globe
            : Network;
    const date = form.data[field];
    const today = malaysiaToday();
    const first = parseISO(minimum);
    const shortcuts = [
        [minimum === today ? 'Today' : 'Earliest', minimum],
        [
            minimum === today ? 'Tomorrow' : 'Next day',
            format(addDays(first, 1), 'yyyy-MM-dd'),
        ],
        [
            minimum === today
                ? 'Next month'
                : format(startOfMonth(addMonths(first, 1)), 'd MMM'),
            format(startOfMonth(addMonths(first, 1)), 'yyyy-MM-dd'),
        ],
    ];
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) close();
            }}
        >
            <DialogContent className="sm:max-w-[460px]">
                <DialogHeader icon={<Icon />}>
                    <DialogTitle>{action}</DialogTitle>
                    <DialogDescription>
                        {label}
                        {starting && (
                            <>
                                {' '}
                                ·{' '}
                                {change.service.rate === null
                                    ? 'No rate set'
                                    : Number(change.service.rate) +
                                      '% current rate'}
                            </>
                        )}
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.send(route, close);
                    }}
                >
                    <div className="grid gap-4">
                        {cancelling ? (
                            <p className="text-sm">
                                Remove the period starting{' '}
                                <strong>
                                    {formatDate(change.period.startsOn)}
                                </strong>
                                ? All other periods will stay unchanged.
                            </p>
                        ) : (
                            <>
                                <div className="grid gap-2">
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-sm font-medium">
                                            {starting
                                                ? 'First day charged'
                                                : 'Last day charged'}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            Malaysia time
                                        </span>
                                    </div>
                                    <DatePicker
                                        label={
                                            starting
                                                ? 'First day charged'
                                                : 'Last day charged'
                                        }
                                        className="h-11 w-full justify-start gap-2.5 rounded-lg px-3 text-base [&_svg]:text-primary"
                                        businessDate={today}
                                        minimum={minimum}
                                        value={date}
                                        disabled={form.processing}
                                        onValueChange={(value) => {
                                            if (value)
                                                form.setData(field, value);
                                        }}
                                    />
                                    <div className="grid grid-cols-3 gap-1 rounded-lg bg-muted p-1">
                                        {shortcuts.map(([title, value]) => (
                                            <button
                                                key={value}
                                                type="button"
                                                disabled={form.processing}
                                                aria-pressed={date === value}
                                                onClick={() =>
                                                    form.setData(field, value)
                                                }
                                                className="rounded-md py-2 text-xs font-medium text-muted-foreground transition-colors hover:text-foreground aria-pressed:bg-background aria-pressed:text-primary aria-pressed:shadow-sm"
                                            >
                                                {title}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                                <p
                                    className="text-sm leading-relaxed text-muted-foreground"
                                    aria-live="polite"
                                >
                                    {starting
                                        ? 'Commission applies to eligible checkouts '
                                        : 'Commission applies through '}
                                    <strong className="font-medium text-foreground">
                                        {starting ? 'from ' : ''}
                                        {formatDate(date)}
                                    </strong>
                                    .{' '}
                                    {starting
                                        ? 'Service settings stay the same.'
                                        : 'Later checkouts are excluded from this period.'}
                                </p>
                            </>
                        )}
                        <InputError
                            message={
                                form.refusal ?? Object.values(form.errors)[0]
                            }
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                            onClick={close}
                        >
                            {cancelling ? 'Keep period' : 'Cancel'}
                        </Button>
                        <Button
                            type="submit"
                            variant={cancelling ? 'destructive' : 'default'}
                            disabled={form.processing}
                        >
                            {form.processing ? 'Saving…' : action}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function PeriodStatus({
    period,
    today,
}: {
    period: Period | null;
    today: string;
}) {
    if (!period) return <StatusBadge>Off</StatusBadge>;
    if (!period.hasStarted)
        return <StatusBadge tone="warning">Scheduled</StatusBadge>;
    if (period.endsOn && period.endsOn < today)
        return <StatusBadge>Ended</StatusBadge>;
    return <StatusBadge tone="success">Active</StatusBadge>;
}

export default function AdminPropertyCommissions({
    property,
    commissionServices,
    commissionHistory,
}: Props) {
    const [change, setChange] = useState<Change | null>(null);
    const today = malaysiaToday();
    return (
        <PropertyShell tab="commissions">
            <PageHeader
                level={2}
                title="Service commissions"
                description="The checkout date determines whether commission applies. The booking date determines the rate."
                actions={
                    <Button
                        asChild
                        size="sm"
                        variant="outline"
                        className="ml-auto"
                    >
                        <Link href={commissions()}>
                            <Settings2 />
                            Platform rates
                        </Link>
                    </Button>
                }
            />
            <div className="grid gap-3 @3xl:grid-cols-2">
                {commissionServices.map((service) => {
                    const direct = service.service === 'booking_engine';
                    const Icon = direct ? Globe : Network;
                    const period = service.period;
                    // History is newest first. A follow-up can already be scheduled while the current period runs.
                    const latest = commissionHistory.find(
                        (row) => row.service === service.service,
                    );
                    const next: Change =
                        latest && !latest.hasStarted
                            ? { kind: 'cancel', period: latest }
                            : period && !period.endsOn
                              ? { kind: 'stop', period }
                              : {
                                    kind: 'start',
                                    service,
                                    minimum:
                                        latest?.endsOn && latest.endsOn >= today
                                            ? format(
                                                  addDays(
                                                      parseISO(latest.endsOn),
                                                      1,
                                                  ),
                                                  'yyyy-MM-dd',
                                              )
                                            : today,
                                };
                    return (
                        <section
                            key={service.service}
                            className="flex flex-col rounded-xl border bg-card text-sm"
                        >
                            <div className="flex flex-1 items-start gap-3 p-4">
                                <span className="hidden size-10 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary @sm:grid">
                                    <Icon className="size-5" />
                                </span>
                                <div className="flex-1">
                                    <h3 className="font-semibold">
                                        {service.label}
                                    </h3>
                                    <p className="text-muted-foreground">
                                        {direct
                                            ? 'Direct online bookings'
                                            : 'Bookings from connected travel sites'}
                                    </p>
                                </div>
                                <div className="text-right">
                                    <div className="text-lg font-semibold tabular-nums">
                                        {service.rate === null
                                            ? 'Not set'
                                            : Number(service.rate) + '%'}
                                    </div>
                                    <div className="text-xs text-muted-foreground">
                                        Current rate
                                    </div>
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center justify-between gap-2 border-t px-4 py-3">
                                <div className="grid gap-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <PeriodStatus
                                            period={period}
                                            today={today}
                                        />
                                        {period && (
                                            <span>
                                                {period.endsOn
                                                    ? 'Through'
                                                    : period.hasStarted
                                                      ? 'Since'
                                                      : 'From'}{' '}
                                                <DateText
                                                    value={
                                                        period.endsOn ??
                                                        period.startsOn
                                                    }
                                                />
                                            </span>
                                        )}
                                    </div>
                                    {next.kind === 'cancel' &&
                                        next.period.id !== period?.id && (
                                            <span>
                                                Next period starts{' '}
                                                <DateText
                                                    value={next.period.startsOn}
                                                />
                                            </span>
                                        )}
                                </div>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    className="ml-auto"
                                    onClick={() => setChange(next)}
                                >
                                    {next.kind === 'cancel'
                                        ? 'Cancel scheduled period'
                                        : next.kind === 'stop'
                                          ? 'Stop commission'
                                          : period
                                            ? 'Schedule next period'
                                            : 'Start commission'}
                                </Button>
                            </div>
                        </section>
                    );
                })}
            </div>
            <section className="grid gap-2">
                <h2 className="font-semibold">Period history</h2>
                {!commissionHistory.length ? (
                    <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                        No periods yet. Start a commission above to record the
                        dates and who set them.
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-left text-sm @2xl:[&_td]:px-4 @2xl:[&_td]:py-3 [&_th]:px-4 [&_th]:py-2.5 [&_th]:font-medium">
                            <thead className="border-b bg-muted/50 text-muted-foreground @max-2xl:sr-only">
                                <tr>
                                    <th>Service</th>
                                    <th>Status</th>
                                    <th>First day</th>
                                    <th>Last day</th>
                                    <th>Created by</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {commissionHistory.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="@max-2xl:grid @max-2xl:grid-cols-[1fr_auto] @max-2xl:gap-1 @max-2xl:px-4 @max-2xl:py-3"
                                    >
                                        <td className="font-medium">
                                            {row.serviceLabel}
                                        </td>
                                        <td>
                                            <PeriodStatus
                                                period={row}
                                                today={today}
                                            />
                                        </td>
                                        <td className="whitespace-nowrap">
                                            <span className="text-xs text-muted-foreground @2xl:hidden">
                                                From{' '}
                                            </span>
                                            <DateText value={row.startsOn} />
                                        </td>
                                        <td className="whitespace-nowrap">
                                            {row.endsOn ? (
                                                <>
                                                    <span className="text-xs text-muted-foreground @2xl:hidden">
                                                        To{' '}
                                                    </span>
                                                    <DateText
                                                        value={row.endsOn}
                                                    />
                                                </>
                                            ) : (
                                                'No end date'
                                            )}
                                        </td>
                                        <td className="col-span-2 break-words text-muted-foreground @max-2xl:text-xs">
                                            <span className="@2xl:hidden">
                                                Created by{' '}
                                            </span>
                                            {row.createdBy ?? '—'}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>
            {change && (
                <PeriodDialog
                    code={property.code}
                    change={change}
                    close={() => setChange(null)}
                />
            )}
        </PropertyShell>
    );
}
