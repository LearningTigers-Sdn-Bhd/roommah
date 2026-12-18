import { Link, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { ChevronDown, ChevronRight } from 'lucide-react';
import { Input } from '@/components/ui/input';
import { useGuestRequest } from '@/hooks/use-guest-request';
import { usePermissions } from '@/hooks/use-permissions';
import { timeline, day } from '@/routes/facilities';
import { facilities } from '@/routes/reservations';
import { show } from '@/routes/events';
type WindowData = {
    rows: { id: number; name: string; capacity: number; unit: string }[];
    cells: {
        facilityId: number;
        date: string;
        booked: number;
        full: boolean;
        tentative: number;
    }[];
};
export type Day = {
    facility: { name: string };
    date: string;
    slots: {
        slot: {
            startsAt: string;
            endsAt: string;
            booked: number;
            capacity: number;
        } | null;
        bookings: {
            id: number;
            startsAt: string;
            endsAt: string;
            reservationId: number | null;
            eventId: number | null;
            reference: string;
            guestName: string | null;
            eventName: string | null;
            quantity: number;
            status: string;
            notes: string | null;
        }[];
    }[];
};
export function Timeline({
    from,
    to,
    dates,
}: {
    from: string;
    to: string;
    dates?: string[];
}) {
    const code = usePage().props.currentProperty!.code;
    const { can } = usePermissions();
    const { send, message, pending } = useGuestRequest();
    const [data, setData] = useState<WindowData>();
    const [detail, setDetail] = useState<Day>();
    const [date, setDate] = useState(from);
    const embedded = Boolean(dates);
    useEffect(() => {
        if (!embedded) return;
        void send<WindowData>(timeline(code, { query: { from, to } })).then(
            (result) => {
                if (result) setData(result);
            },
        );
    }, [code, embedded, from, to, send]);

    async function open(id: number, d: string) {
        setDetail(undefined);
        setDetail(await send<Day>(day([code, id], { query: { date: d } })));
    }
    const details = detail && (
        <section>
            <h3 className="font-semibold">
                {detail.facility.name} · {detail.date}
            </h3>
            {detail.slots.map(({ slot, bookings }) => (
                <div className="mt-3" key={slot?.startsAt ?? 'day'}>
                    {slot && (
                        <p>
                            {slot.startsAt} – {slot.endsAt} · {slot.booked}/
                            {slot.capacity}
                        </p>
                    )}
                    {!bookings.length && 'No bookings.'}
                    {bookings.map((b) => (
                        <p key={b.id}>
                            {b.startsAt} – {b.endsAt} · {b.quantity} ·{' '}
                            {b.status} · {b.guestName} {b.eventName} {b.notes}{' '}
                            {b.reservationId ? (
                                <Link
                                    className="underline"
                                    href={facilities([code, b.reservationId])}
                                >
                                    {b.reference}
                                </Link>
                            ) : (
                                b.eventId &&
                                can('events.view') && (
                                    <Link
                                        className="underline"
                                        href={show([code, b.eventId])}
                                    >
                                        {b.reference}
                                    </Link>
                                )
                            )}
                        </p>
                    ))}
                </div>
            ))}
        </section>
    );
    async function toggle() {
        setDetail(undefined);
        setData(
            data
                ? undefined
                : await send<WindowData>(
                      timeline(code, { query: { from, to } }),
                  ),
        );
    }
    if (dates) {
        if (data?.rows.length === 0) return null;
        const columns = dates.length + 1;
        const cells = new Map(
            data?.cells.map((c) => [c.facilityId + '-' + c.date, c]),
        );
        return (
            <>
                <tr className="bg-foreground/[.045]">
                    <th className="border-t text-left" colSpan={columns}>
                        <button
                            className="sticky left-0 flex min-h-8 items-center gap-2 px-3 text-xs font-semibold hover:text-primary"
                            aria-expanded={!!data}
                            disabled={pending}
                            onClick={toggle}
                        >
                            {data ? (
                                <ChevronDown className="size-3.5" />
                            ) : (
                                <ChevronRight className="size-3.5" />
                            )}{' '}
                            Facilities
                        </button>
                    </th>
                </tr>
                {(pending || message) && (
                    <tr>
                        <td
                            colSpan={columns}
                            className="p-2 text-sm"
                            role="status"
                        >
                            {pending ? 'Loading…' : message}
                        </td>
                    </tr>
                )}
                {data?.rows.map((r) => (
                    <tr key={r.id} className="text-xs">
                        <th
                            scope="row"
                            className="sticky left-0 z-10 border-t border-r bg-card px-3 py-1 text-left"
                        >
                            <div className="truncate" title={r.name}>
                                {r.name}
                            </div>
                            <span className="font-normal text-muted-foreground">
                                {r.capacity} {r.unit}
                            </span>
                        </th>
                        {dates.map((d) => {
                            const cell = cells.get(r.id + '-' + d);
                            const label = cell
                                ? (cell.full
                                      ? 'Full'
                                      : cell.booked + ' booked') +
                                  (cell.tentative
                                      ? ' · ' + cell.tentative + ' tentative'
                                      : '')
                                : 'No bookings';
                            return (
                                <td key={d} className="border-t border-r p-0">
                                    <button
                                        aria-label={
                                            r.name + ' · ' + d + ' · ' + label
                                        }
                                        title={label}
                                        disabled={pending}
                                        onClick={() => open(r.id, d)}
                                        className="min-h-11 w-full hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-inset"
                                    >
                                        {cell && label}
                                    </button>
                                </td>
                            );
                        })}
                    </tr>
                ))}
                {detail && (
                    <tr>
                        <td colSpan={columns} className="border-t p-3 text-sm">
                            <div className="sticky left-0 max-w-[70vw]">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="float-right"
                                    onClick={() => setDetail(undefined)}
                                >
                                    Close details
                                </Button>
                                {details}
                            </div>
                        </td>
                    </tr>
                )}
            </>
        );
    }
    return (
        <section className="grid min-w-0 gap-2 py-1">
            <Button
                aria-expanded={!!data}
                className="justify-start text-xs"
                variant="ghost"
                disabled={pending}
                onClick={toggle}
            >
                {data ? <ChevronDown /> : <ChevronRight />} Facilities
            </Button>
            {data && (
                <>
                    <label>
                        Inspect a date
                        <Input
                            type="date"
                            min={from}
                            max={to}
                            value={date}
                            onChange={(e) => setDate(e.target.value)}
                        />
                    </label>
                    {!data.rows.length && 'No facilities.'}
                    {data.rows.map((r) => (
                        <div
                            key={r.id}
                            className="flex flex-wrap items-center gap-2 border-t pt-2"
                        >
                            <Button
                                variant="outline"
                                disabled={pending || !date}
                                onClick={() => open(r.id, date)}
                            >
                                {r.name} · {r.capacity} {r.unit}
                            </Button>
                            {data.cells
                                .filter((c) => c.facilityId === r.id)
                                .map((c) => (
                                    <Button
                                        variant="secondary"
                                        disabled={pending}
                                        key={c.date}
                                        onClick={() => open(r.id, c.date)}
                                    >
                                        {c.date} · {c.booked} booked{' '}
                                        {c.full && ' · Full'} · {c.tentative}{' '}
                                        tentative
                                    </Button>
                                ))}
                        </div>
                    ))}
                </>
            )}
            <p role="status">{pending ? 'Loading…' : message}</p>
            {details}
        </section>
    );
}
