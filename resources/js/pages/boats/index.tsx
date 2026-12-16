import { Head, Link, usePage, useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/app/page-header';
import { BoatRun, type Run } from '@/features/transportation/boat-run';
import type { Fleet } from '@/features/transportation/boat-fields';
import { Pick } from '@/features/transportation/setup';
import { Trip } from '@/features/transportation/trip';
import boats from '@/routes/boats';
import { transport } from '@/routes/reservations';
type Passenger = {
    legId: number | null;
    unitId: number;
    reservationId: number;
    reservation: string;
    room: string;
    leadGuest: string | null;
    phone: string | null;
    total: number;
    boarded: boolean;
    note: string | null;
    direction: string;
    time: string;
};
type Group = Run & {
    key: string;
    title: string;
    kind: string;
    taken: number;
    boarded: number;
    seats: number | null;
    isMain: boolean;
    rows: Passenger[];
    jobs?: (Run & { title: string })[];
};
type Props = Fleet & {
    date: string;
    today: string;
    isPast: boolean;
    direction: string;
    groups: Group[];
    can: { manage: boolean };
};
export default function Boats(props: Props) {
    const { date, direction, groups, can, isPast, today } = props;
    const { currentProperty, supportAccess } = usePage().props;
    const code = currentProperty!.code;
    const edit = can.manage && !isPast && !supportAccess;
    const f = useForm({ date, direction });
    return (
        <div
            key={date}
            className="mx-auto grid w-full max-w-6xl min-w-0 gap-5 p-4 sm:p-8"
        >
            <Head title="Boats" />
            <PageHeader
                title="Boats"
                description={date === today ? 'Today' : date}
            />
            <form
                className="flex flex-wrap items-end gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    f.submit(boats.index(code));
                }}
            >
                <label>
                    Date
                    <Input
                        type="date"
                        required
                        value={f.data.date}
                        onChange={(e) => f.setData('date', e.target.value)}
                    />
                </label>
                <Pick
                    label="Direction"
                    options={['both', 'in', 'out', 'other'].map((id) => ({
                        id,
                        name: id,
                    }))}
                    value={f.data.direction}
                    onChange={(v) => f.setData('direction', v)}
                />
                <Button disabled={f.processing}>Show board</Button>
                <a
                    className="underline"
                    href={boats.manifest.url(code, {
                        query: { date, direction, format: 'pdf' },
                    })}
                >
                    Manifest PDF
                </a>
            </form>
            {edit && <BoatRun fleet={props} date={date} />}
            {!groups.length && 'No trips for this filter.'}
            {groups.map((g) => (
                <Card key={g.key} className="min-w-0 gap-3 p-4">
                    <h2 className="text-lg font-semibold">
                        {g.leavesAt} {g.title} {g.cancelled && ' · Cancelled'}
                    </h2>
                    {g.kind === 'sailing' && (
                        <>
                            <p>
                                {g.boat ?? 'Unassigned'} · {g.pickupPoint} ·
                                Arrives {g.arrivesAt} ·{' '}
                                {g.crew.map((c) => c.name).join(', ')}
                            </p>
                            <p>{g.note}</p>
                            {edit && (
                                <>
                                    <BoatRun
                                        key={g.runId}
                                        fleet={props}
                                        date={date}
                                        row={g}
                                    />
                                    {g.isMain && g.departureId && (
                                        <BoatRun
                                            fleet={props}
                                            date={date}
                                            row={g}
                                            additional
                                        />
                                    )}
                                </>
                            )}
                        </>
                    )}
                    {g.jobs?.map((j) => (
                        <div key={j.runId}>
                            <p>
                                {j.time} · {j.title} · {j.boat} ·{' '}
                                {j.crew.map((m) => m.name).join(', ')} ·{' '}
                                {j.note} {j.done && ' · Done'}
                            </p>
                            {edit && (
                                <BoatRun date={date} fleet={props} row={j} />
                            )}
                        </div>
                    ))}
                    {!g.jobs && (
                        <p className="text-sm text-muted-foreground">
                            {g.taken} booked · {g.boarded} boarded ·{' '}
                            {g.seats ?? '—'} seats
                        </p>
                    )}
                    {g.rows.map((p) => (
                        <div
                            className="grid gap-2 border-t pt-3"
                            key={p.unitId + '-' + p.direction + '-' + p.legId}
                        >
                            <Link
                                className="underline"
                                href={transport([code, p.reservationId])}
                            >
                                {p.time} · {p.reservation} · {p.room} ·{' '}
                                {p.total} guests
                            </Link>
                            <p>
                                {p.leadGuest} {p.phone}{' '}
                                {p.boarded && ' · Boarded'}
                            </p>
                            {edit && p.legId && !g.cancelled ? (
                                <Trip
                                    label="Boarded"
                                    ticked={p.boarded}
                                    note={p.note}
                                    endpoint={boats.trips.update([
                                        code,
                                        p.legId,
                                    ])}
                                />
                            ) : (
                                p.note
                            )}
                        </div>
                    ))}
                </Card>
            ))}
        </div>
    );
}
