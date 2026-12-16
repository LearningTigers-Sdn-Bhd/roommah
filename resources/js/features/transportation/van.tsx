import { Editor } from '@/components/app/editor';
import { Pick } from '@/components/app/pick';
import { usePage } from '@inertiajs/react';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import transfers from '@/routes/transfers';
type Item = { id: number; name: string };
type Team = { vehicle: Item | null; driver: Item | null; guide: Item | null };
export type Leg = Team & {
    legId: number;
    reservationId: number;
    reservation: string;
    room: string;
    direction: string;
    pickupTime: string;
    routeName: string | null;
    place: string | null;
    part: number;
    partCount: number;
    handoverNote: string | null;
    total: number;
    flightNumber: string | null;
    bags: number | null;
    note: string | null;
    ticked: boolean;
    leadGuest: string | null;
    phone: string | null;
};
export type Job = Team & {
    runId: number;
    time: string;
    jobType: string;
    title: string;
    note: string | null;
    done: boolean;
    clashesWith: number[];
};
export type Board = {
    date: string;
    view: string;
    isPast: boolean;
    can: { manage: boolean };
    groups: (Team & {
        key: string;
        title: string;
        leavesAt: string | null;
        endsAt: string | null;
        rows: Leg[];
        taken: number;
        seats: number | null;
        overSeats: boolean;
        clashesWith: number[];
        jobClashes: number[];
    })[];
    jobs: Job[];
    vehicles: App.Data.Transportation.TransportVehicleData[];
    crew: Item[];
    jobTypes: { value: string; label: string }[];
    summary: { guests: number; trips: number; noVan: number };
};
export function Van({
    board,
    job,
    legs,
    clear,
}: {
    board: Board;
    job?: Job;
    legs?: Leg[];
    clear?: () => void;
}) {
    const code = usePage().props.currentProperty!.code;
    const team = job ?? legs?.[0];
    const f = useRefusableForm({
        date: board.date,
        leg_ids: legs?.map((l) => l.legId) ?? [],
        pickup_time: legs?.length === 1 ? legs[0].pickupTime : '',
        leaves_at: job?.time ?? '',
        vehicle_id: team?.vehicle?.id ?? null,
        driver_id: team?.driver?.id ?? null,
        guide_id: team?.guide?.id ?? null,
        job_type: job?.jobType ?? board.jobTypes[0]?.value,
        note: job?.note ?? '',
    });
    const action = useRefusableForm({ done: !job?.done });
    return (
        <Editor
            title={
                legs
                    ? 'Assign ' + legs.length + ' selected legs'
                    : job
                      ? 'Edit job'
                      : 'Add van job'
            }
            open={!!legs}
            pending={f.processing || action.processing}
            refusal={f.refusal ?? action.refusal}
            errors={f.errors}
            save={() => {
                if (
                    legs &&
                    !window.confirm(
                        'Apply these vehicle and crew choices to every selected leg? Empty choices clear assignments.',
                    )
                )
                    return;
                f.send(
                    legs
                        ? legs.length === 1
                            ? transfers.assign([code, legs[0].legId])
                            : transfers.run(code)
                        : job
                          ? transfers.jobs.update([code, job.runId])
                          : transfers.jobs.store(code),
                    () => {
                        if (legs) clear?.();
                        else if (!job) f.reset();
                    },
                );
            }}
        >
            {legs ? (
                <label>
                    Pickup time (blank keeps current)
                    <Input
                        type="time"
                        value={f.data.pickup_time}
                        onChange={(e) =>
                            f.setData('pickup_time', e.target.value)
                        }
                    />
                </label>
            ) : (
                <>
                    <Pick
                        label="Job"
                        value={f.data.job_type}
                        options={board.jobTypes.map((t) => ({
                            id: t.value,
                            name: t.label,
                        }))}
                        onChange={(v) => f.setData('job_type', v)}
                    />
                    <label>
                        Leaves
                        <Input
                            type="time"
                            required
                            value={f.data.leaves_at}
                            onChange={(e) =>
                                f.setData('leaves_at', e.target.value)
                            }
                        />
                    </label>
                    <label>
                        Note
                        <Input
                            maxLength={500}
                            value={f.data.note}
                            onChange={(e) => f.setData('note', e.target.value)}
                        />
                    </label>
                </>
            )}
            <Pick
                optional
                label="Van"
                options={board.vehicles.filter((v) => v.active)}
                value={f.data.vehicle_id}
                onChange={(v) => f.setData('vehicle_id', Number(v) || null)}
            />
            <Pick
                optional
                label="Driver"
                options={board.crew}
                value={f.data.driver_id}
                onChange={(v) => f.setData('driver_id', Number(v) || null)}
            />
            <Pick
                optional
                label="Guide"
                options={board.crew}
                value={f.data.guide_id}
                onChange={(v) => f.setData('guide_id', Number(v) || null)}
            />
            {job && (
                <>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() =>
                            action.send(transfers.jobs.done([code, job.runId]))
                        }
                    >
                        {job.done ? 'Reopen' : 'Mark done'}
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        onClick={() => {
                            if (window.confirm('Delete this van job?'))
                                action.send(
                                    transfers.jobs.destroy([code, job.runId]),
                                );
                        }}
                    >
                        Delete job
                    </Button>
                </>
            )}
        </Editor>
    );
}
