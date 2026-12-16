import { Editor } from '@/components/app/editor';
import { Pick } from '@/components/app/pick';
import { Head, usePage, useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/app/page-header';
import { Timeline } from '@/features/facilities/timeline';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { index, assign } from '@/routes/activities';
type Person = { id: number; name: string; active: boolean };
type Slot = {
    date: string;
    startsAt: string;
    endsAt: string;
    facilityId: number;
    facility: string;
    booked: number;
    capacity: number;
    unit: string;
    guideId: number | null;
    boatmanId: number | null;
    boatId: number | null;
    needsGuide: boolean;
    needsBoat: boolean;
};
type Props = {
    date: string;
    view: string;
    from: string;
    to: string;
    slots: Slot[];
    guides: Person[];
    boats: Person[];
    canAssign: boolean;
};
function Assignment({
    s,
    guides,
    boats,
}: {
    s: Slot;
    guides: Person[];
    boats: Person[];
}) {
    const code = usePage().props.currentProperty!.code;
    const f = useRefusableForm({
        date: s.date,
        starts_at: s.startsAt,
        ends_at: s.endsAt,
        facility_guide_id: s.guideId,
        facility_boatman_id: s.boatmanId,
        facility_boat_id: s.boatId,
    });
    return (
        <Editor
            title="Assign crew"
            pending={f.processing}
            errors={f.errors}
            refusal={f.refusal}
            save={() => f.send(assign([code, s.facilityId]))}
        >
            <Pick
                optional
                label="Guide"
                options={guides.filter((p) => p.active)}
                value={f.data.facility_guide_id}
                onChange={(v) =>
                    f.setData('facility_guide_id', Number(v) || null)
                }
            />
            <Pick
                optional
                label="Boatman"
                options={guides.filter((p) => p.active)}
                value={f.data.facility_boatman_id}
                onChange={(v) =>
                    f.setData('facility_boatman_id', Number(v) || null)
                }
            />
            <Pick
                optional
                label="Boat"
                options={boats.filter((p) => p.active)}
                value={f.data.facility_boat_id}
                onChange={(v) =>
                    f.setData('facility_boat_id', Number(v) || null)
                }
            />
        </Editor>
    );
}
export default function Activities({
    date,
    view,
    from,
    to,
    slots,
    guides,
    boats,
    canAssign,
}: Props) {
    const { currentProperty, supportAccess } = usePage().props;
    const f = useForm({ date, view });
    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-5 p-4 sm:p-8">
            <Head title="Activities" />
            <PageHeader title="Activities" description={from + ' – ' + to} />
            <form
                className="flex flex-wrap items-end gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    f.submit(index(currentProperty!.code));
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
                    label="View"
                    options={['day', 'week'].map((id) => ({ id, name: id }))}
                    value={f.data.view}
                    onChange={(v) => f.setData('view', v)}
                />
                <Button disabled={f.processing}>Show calendar</Button>
            </form>
            <Timeline key={from + to} from={from} to={to} />
            {!slots.length && 'No activity sessions for these dates.'}
            {Object.entries(Object.groupBy(slots, (s) => s.date)).map(
                ([d, items]) => (
                    <section key={d}>
                        <h2 className="mb-2 text-lg font-semibold">{d}</h2>
                        <div className="grid gap-3 lg:grid-cols-2">
                            {items?.map((s) => (
                                <Card
                                    className="min-w-0 gap-2 p-4"
                                    key={s.facilityId + s.startsAt + s.endsAt}
                                >
                                    <h3 className="font-semibold">
                                        {s.startsAt} – {s.endsAt} · {s.facility}
                                    </h3>
                                    <p>
                                        {s.booked} booked · Capacity{' '}
                                        {s.capacity} {s.unit}
                                    </p>
                                    <p>
                                        {guides.find((g) => g.id === s.guideId)
                                            ?.name ??
                                            (s.needsGuide
                                                ? 'Guide needed'
                                                : '')}{' '}
                                        {
                                            guides.find(
                                                (g) => g.id === s.boatmanId,
                                            )?.name
                                        }{' '}
                                        {boats.find((b) => b.id === s.boatId)
                                            ?.name ??
                                            (s.needsBoat ? 'Boat needed' : '')}
                                    </p>
                                    {canAssign && !supportAccess && (
                                        <Assignment
                                            s={s}
                                            guides={guides}
                                            boats={boats}
                                        />
                                    )}
                                </Card>
                            ))}
                        </div>
                    </section>
                ),
            )}
        </div>
    );
}
