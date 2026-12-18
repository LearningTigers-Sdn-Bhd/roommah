import { Editor } from '@/components/app/editor';
import { Pick } from '@/components/app/pick';
import { usePage, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { useState } from 'react';
import { dateLabel } from '@/features/front-desk/board';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetDescription,
} from '@/components/ui/sheet';
import { useGuestRequest } from '@/hooks/use-guest-request';
import { day } from '@/routes/facilities';
import { facilities } from '@/routes/reservations';
import {
    BookingForm,
    type BookingOptions,
} from '@/features/facilities/booking-form';
import type { Day } from '@/features/facilities/timeline';
import { Input } from '@/components/ui/input';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { index, assign } from '@/routes/activities';
type Person = { id: number; name: string; active: boolean };
export type Slot = {
    date: string;
    startsAt: string;
    endsAt: string;
    facilityId: number;
    facility: string;
    booked: number;
    bookings: number;
    isSession: boolean;
    capacity: number;
    unit: string;
    guideId: number | null;
    boatmanId: number | null;
    boatId: number | null;
    needsGuide: boolean;
    needsBoat: boolean;
};
export type Props = {
    today: string;
    activities: { id: number; name: string; active: boolean }[];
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
export function Session({
    s,
    guides,
    boats,
    canAssign,
    close,
}: Pick<Props, 'guides' | 'boats' | 'canAssign'> & {
    s: Slot;
    close: () => void;
}) {
    const { currentProperty, propertyCurrency, currencyDecimals } =
        usePage().props;
    const code = currentProperty!.code;
    const { send, pending, message } = useGuestRequest();
    const [options, setOptions] = useState<BookingOptions>();
    const [ref, setRef] = useState('');
    const [notice, setNotice] = useState('');
    const [detail, setDetail] = useState<Day>();
    const bookings = detail?.slots.find(
        (row) =>
            row.slot?.startsAt === s.startsAt && row.slot.endsAt === s.endsAt,
    )?.bookings;
    async function book() {
        setNotice('');
        const data = await send<BookingOptions>(
            index(code, { query: { reference: ref.trim() } }),
        );
        if (!data) {
            setNotice('Check the reservation reference and try again.');
            return;
        }
        if (
            !data.units.length ||
            !data.facilities.some((a) => a.id === s.facilityId)
        ) {
            setNotice(
                'No eligible stay or active activity for this reservation.',
            );
            return;
        }
        setOptions(data);
    }
    return (
        <Sheet
            open
            onOpenChange={(v) => {
                if (!v) close();
            }}
        >
            <SheetContent className="overflow-y-auto sm:max-w-lg">
                <SheetHeader>
                    <SheetTitle>{s.facility}</SheetTitle>
                    <SheetDescription>
                        {dateLabel(s.date)} · {s.startsAt} – {s.endsAt}
                    </SheetDescription>
                </SheetHeader>
                <div className="grid gap-4 px-5 pb-6 text-sm">
                    <p>
                        {s.booked} of {s.capacity} {s.unit} booked ·{' '}
                        {s.bookings} bookings
                    </p>
                    {canAssign && s.booked < s.capacity && s.isSession && (
                        <form
                            className="grid gap-2 rounded-xl border p-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                void book();
                            }}
                        >
                            <label className="grid gap-2 font-medium">
                                Reservation reference
                                <Input
                                    placeholder="Enter the guest’s booking reference"
                                    required
                                    maxLength={100}
                                    value={ref}
                                    onChange={(e) => setRef(e.target.value)}
                                />
                            </label>
                            <Button disabled={pending || !ref.trim()}>
                                Book activity
                            </Button>
                        </form>
                    )}
                    {canAssign && (
                        <Assignment s={s} guides={guides} boats={boats} />
                    )}
                    {!detail && (
                        <Button
                            variant="outline"
                            disabled={pending}
                            onClick={async () =>
                                setDetail(
                                    await send<Day>(
                                        day([code, s.facilityId], {
                                            query: { date: s.date },
                                        }),
                                    ),
                                )
                            }
                        >
                            View session bookings
                        </Button>
                    )}
                    {(notice || message) && (
                        <p role="alert" className="text-destructive">
                            {notice || message}
                        </p>
                    )}
                    {bookings?.length === 0 && (
                        <p>No bookings for this session.</p>
                    )}
                    {bookings?.map((b) => (
                        <div key={b.id} className="grid gap-1 border-t pt-3">
                            <b>{b.guestName ?? b.eventName ?? b.reference}</b>
                            <p>
                                {b.quantity} {s.unit} · {b.status}
                            </p>
                            {b.notes && <p>{b.notes}</p>}
                            {b.reservationId && (
                                <Link
                                    className="underline"
                                    href={facilities([code, b.reservationId])}
                                >
                                    Open {b.reference}
                                </Link>
                            )}
                        </div>
                    ))}
                </div>
                {options && (
                    <BookingForm
                        {...options}
                        property={code}
                        session={s}
                        money={{
                            currency: propertyCurrency!,
                            decimals: currencyDecimals ?? 2,
                        }}
                        onClose={close}
                    />
                )}
            </SheetContent>
        </Sheet>
    );
}
