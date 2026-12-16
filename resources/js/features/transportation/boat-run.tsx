import { Editor } from '@/components/app/editor';
import { Pick } from '@/components/app/pick';
import { usePage } from '@inertiajs/react';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Crew, Times, type Fleet, type Person } from './boat-fields';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import runs from '@/routes/boats/runs';
import sailings from '@/routes/boats/sailings';
export type Run = {
    departureId?: number | null;
    runId: number | null;
    leavesAt?: string;
    arrivesAt?: string | null;
    direction?: string;
    pickupPoint?: string | null;
    crew: (Person & { inCharge: boolean })[];
    boat: string | null;
    vehicleId: number | null;
    note: string | null;
    cancelled?: boolean;
    jobType?: string;
    time?: string;
    done?: boolean;
};
export function BoatRun({
    fleet,
    date,
    row: r,
    additional = false,
}: {
    fleet: Fleet;
    date: string;
    row?: Run;
    additional?: boolean;
}) {
    const code = usePage().props.currentProperty!.code;
    const dep = r?.departureId;
    const id = additional ? null : r?.runId;
    const f = useRefusableForm({
        date,
        additional,
        kind: r?.jobType ? 'job' : 'guests',
        job_type: r?.jobType ?? 'staff',
        done: r?.done ?? false,
        direction: r?.direction ?? 'in',
        leaves_at: r?.leavesAt ?? r?.time ?? '',
        arrives_at: r?.arrivesAt ?? '',
        pickup_point: r?.pickupPoint ?? '',
        note: additional ? '' : (r?.note ?? ''),
        vehicle_id: additional ? null : (r?.vehicleId ?? null),
        crew: additional
            ? []
            : (r?.crew
                  .slice()
                  .sort((a, b) => Number(b.inCharge) - Number(a.inCharge))
                  .map((m) => m.id) ?? []),
        cancelled: additional ? false : (r?.cancelled ?? false),
    });
    const reset = useRefusableForm({});
    const job = f.data.kind === 'job';
    return (
        <Editor
            title={
                additional
                    ? 'Add parallel sailing'
                    : r
                      ? 'Edit run'
                      : 'Add independent run'
            }
            pending={f.processing || reset.processing}
            errors={f.errors}
            refusal={f.refusal ?? reset.refusal}
            save={() => {
                if (
                    r &&
                    !additional &&
                    !window.confirm('Save these run changes?')
                )
                    return;
                f.send(
                    dep
                        ? id
                            ? sailings.update([code, dep, date, id])
                            : sailings.store([code, dep, date])
                        : id
                          ? runs.update([code, id])
                          : runs.store(code),
                    () => {
                        if ((!id && !dep) || additional) f.reset();
                    },
                );
            }}
        >
            {!r && (
                <Pick
                    label="Run"
                    value={f.data.kind}
                    options={[
                        { id: 'guests', name: 'Guests' },
                        { id: 'job', name: 'Job' },
                    ]}
                    onChange={(v) => f.setData('kind', v)}
                />
            )}
            {job && (
                <>
                    <Pick
                        label="Job"
                        value={f.data.job_type}
                        options={[
                            'diesel',
                            'linen',
                            'supplies',
                            'staff',
                            'maintenance',
                            'other',
                        ].map((id) => ({ id, name: id }))}
                        onChange={(v) => f.setData('job_type', v)}
                    />
                    <label>
                        <input
                            type="checkbox"
                            checked={f.data.done}
                            onChange={(e) =>
                                f.setData('done', e.target.checked)
                            }
                        />{' '}
                        Done
                    </label>
                </>
            )}
            <Times
                job={job}
                scheduled={!!dep}
                value={f.data}
                change={(patch) => f.setData({ ...f.data, ...patch })}
            />
            <Pick
                label="Boat"
                optional={!additional}
                options={fleet.vehicles.map((v) => ({
                    ...v,
                    name: v.name + (v.seats ? ' · ' + v.seats + ' seats' : ''),
                }))}
                value={f.data.vehicle_id}
                onChange={(v) => f.setData('vehicle_id', Number(v) || null)}
            />
            <Crew
                members={fleet.crew}
                selected={f.data.crew}
                change={(v) => f.setData('crew', v)}
            />
            <label>
                Note
                <Input
                    value={f.data.note}
                    maxLength={500}
                    onChange={(e) => f.setData('note', e.target.value)}
                />
            </label>
            {dep && !additional && (
                <>
                    <label>
                        <input
                            type="checkbox"
                            checked={f.data.cancelled}
                            onChange={(e) =>
                                f.setData('cancelled', e.target.checked)
                            }
                        />{' '}
                        Cancel sailing
                    </label>
                    {id && (
                        <Button
                            type="button"
                            variant="destructive"
                            onClick={() => {
                                if (
                                    window.confirm(
                                        'Reset this sailing to the timetable or remove the extra run?',
                                    )
                                )
                                    reset.send(
                                        sailings.destroy([code, dep, date, id]),
                                    );
                            }}
                        >
                            Reset sailing
                        </Button>
                    )}
                </>
            )}
        </Editor>
    );
}
