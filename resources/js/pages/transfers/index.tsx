import { Head, Link, usePage, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/app/page-header';
import { Van, type Board } from '@/features/transportation/van';
import { Pick } from '@/features/transportation/setup';
import { Trip } from '@/features/transportation/trip';
import transfers from '@/routes/transfers';
import { transport } from '@/routes/reservations';
export default function Transfers(board: Board) {
    const { date, groups, view, summary, jobs } = board;
    const { currentProperty, supportAccess } = usePage().props;
    const code = currentProperty!.code;
    const edit = board.can.manage && !board.isPast && !supportAccess;
    const [selected, select] = useState<number[]>([]);
    const legs = groups
        .flatMap((g) => g.rows)
        .sort((a, b) => a.pickupTime.localeCompare(b.pickupTime));
    const chosen = legs.filter((l) => selected.includes(l.legId));
    const f = useForm({ date, view });
    return (
        <div
            key={date}
            className="mx-auto grid w-full max-w-6xl min-w-0 gap-5 p-4 sm:p-8"
        >
            <Head title="Transfers" />
            <PageHeader
                title="Transfers"
                description={
                    summary.guests +
                    ' guests · ' +
                    summary.trips +
                    ' runs · ' +
                    summary.noVan +
                    ' unassigned'
                }
            />
            <form
                className="flex flex-wrap items-end gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    f.submit(transfers.index(code), {
                        onSuccess: () => select([]),
                    });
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
                    label="Group by"
                    options={[
                        { id: 'list', name: 'Pickup time' },
                        { id: 'vans', name: 'Van' },
                    ]}
                    value={f.data.view}
                    onChange={(v) => f.setData('view', v)}
                />
                <Button disabled={f.processing}>Show board</Button>
                <a
                    className="underline"
                    href={transfers.manifest.url(code, {
                        query: {
                            date,
                            format: 'pdf',
                            ...(chosen.length
                                ? { rowKeys: chosen.map((l) => l.legId) }
                                : {}),
                        },
                    })}
                >
                    {chosen.length ? 'Selected manifest' : 'Manifest'} PDF
                </a>
            </form>
            {edit && chosen.length > 0 && (
                <Van
                    board={board}
                    key={selected.join()}
                    legs={chosen}
                    clear={() => select([])}
                />
            )}
            {!legs.length && 'No transfers on this date.'}
            {(view === 'vans'
                ? groups
                : [{ key: 'list', title: 'Pickups', rows: legs }]
            ).map((g) => (
                <Card key={g.key} className="min-w-0 gap-3 p-4">
                    <h2 className="text-lg font-semibold">{g.title}</h2>
                    {'vehicle' in g && (
                        <>
                            <p>
                                {g.vehicle?.name} {g.leavesAt} – {g.endsAt} ·{' '}
                                {g.taken} guests · {g.seats ?? '—'} seats
                            </p>
                            <p className="text-destructive">
                                {g.overSeats && 'Over capacity. '}
                                {!!(
                                    g.clashesWith.length || g.jobClashes.length
                                ) &&
                                    'Schedule conflict. Check vehicle assignments.'}
                            </p>
                        </>
                    )}
                    {g.rows.map((p) => (
                        <div className="grid gap-2 border-t pt-3" key={p.legId}>
                            <label>
                                <input
                                    type="checkbox"
                                    checked={selected.includes(p.legId)}
                                    onChange={(e) =>
                                        select(
                                            e.target.checked
                                                ? [...selected, p.legId]
                                                : selected.filter(
                                                      (id) => id !== p.legId,
                                                  ),
                                        )
                                    }
                                />{' '}
                                {p.pickupTime} · {p.direction} · {p.routeName} ·{' '}
                                {p.place} · Leg {p.part}/{p.partCount}
                            </label>
                            <Link
                                className="underline"
                                href={transport([code, p.reservationId])}
                            >
                                {p.reservation} · {p.room} · {p.total} guests
                            </Link>
                            <p>
                                {p.leadGuest} {p.phone} {p.flightNumber} ·{' '}
                                {p.bags ?? '—'} bags ·{' '}
                                {p.vehicle?.name ?? 'Unassigned'} ·{' '}
                                {p.driver?.name} {p.guide?.name}
                            </p>
                            <p>{p.handoverNote}</p>
                            {edit ? (
                                <Trip
                                    label="Complete"
                                    ticked={p.ticked}
                                    note={p.note}
                                    endpoint={transfers.legs.update([
                                        code,
                                        p.legId,
                                    ])}
                                />
                            ) : (
                                <p>
                                    {p.ticked && 'Complete'} {p.note}
                                </p>
                            )}
                        </div>
                    ))}
                </Card>
            ))}
            <h2 className="text-xl font-semibold">Van jobs</h2>
            {edit && <Van board={board} />}
            {!jobs.length && 'No jobs scheduled.'}
            {jobs.map((j) => (
                <div key={j.runId + '-' + j.done}>
                    <p>
                        {j.time} · {j.title} · {j.vehicle?.name} ·{' '}
                        {j.driver?.name} {j.guide?.name} · {j.note}{' '}
                        {j.done && ' · Done'}{' '}
                        {!!j.clashesWith.length && ' · Schedule conflict'}
                    </p>
                    {edit && <Van board={board} job={j} />}
                </div>
            ))}
        </div>
    );
}
