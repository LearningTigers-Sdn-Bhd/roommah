import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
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
type Day = {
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
export function Timeline({ from, to }: { from: string; to: string }) {
    const code = usePage().props.currentProperty!.code;
    const { can } = usePermissions();
    const { send, message, pending } = useGuestRequest();
    const [data, setData] = useState<WindowData>();
    const [detail, setDetail] = useState<Day>();
    const [date, setDate] = useState(from);
    async function open(id: number, d: string) {
        setDetail(undefined);
        setDetail(await send<Day>(day([code, id], { query: { date: d } })));
    }
    return (
        <Card className="p-4">
            <Button
                variant="outline"
                disabled={pending}
                onClick={async () =>
                    setData(
                        await send<WindowData>(
                            timeline(code, { query: { from, to } }),
                        ),
                    )
                }
            >
                Facility timeline · {from} – {to}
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
            {detail && (
                <section>
                    <h3 className="font-semibold">
                        {detail.facility.name} · {detail.date}
                    </h3>
                    {detail.slots.map(({ slot, bookings }) => (
                        <div className="mt-3" key={slot?.startsAt ?? 'day'}>
                            {slot && (
                                <p>
                                    {slot.startsAt} – {slot.endsAt} ·{' '}
                                    {slot.booked}/{slot.capacity}
                                </p>
                            )}
                            {!bookings.length && 'No bookings.'}
                            {bookings.map((b) => (
                                <p key={b.id}>
                                    {b.startsAt} – {b.endsAt} · {b.quantity} ·{' '}
                                    {b.status} · {b.guestName} {b.eventName}{' '}
                                    {b.notes}{' '}
                                    {b.reservationId ? (
                                        <Link
                                            className="underline"
                                            href={facilities([
                                                code,
                                                b.reservationId,
                                            ])}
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
            )}
        </Card>
    );
}
