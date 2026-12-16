import { Editor } from '@/components/app/editor';
import { Pick } from '@/components/app/pick';
import { usePage } from '@inertiajs/react';
import { Input } from '@/components/ui/input';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import api from '@/routes/events';
import type { EventDetail } from './editor';
export type Booking = {
    id: number;
    facilityId: number;
    facilityName: string;
    date: string;
    startsAt: string;
    endsAt: string;
    quantity: number;
    children: number;
    private: boolean;
    unitAmount: string | null;
    amount: string | null;
    notes: string | null;
    posted: boolean;
    status: string;
};
export function BookingEditor({
    event,
    facilities,
    row: r,
    saved,
}: {
    event: EventDetail;
    facilities: App.Data.Facilities.FacilityData[];
    row?: Booking;
    saved: () => void;
}) {
    const code = usePage().props.currentProperty!.code;
    const f = useRefusableForm({
        facility_id: r ? undefined : facilities.find((x) => x.active)?.id,
        booking_date: r?.date ?? event.startsOn,
        starts_at: r?.startsAt ?? '',
        ends_at: r?.endsAt ?? '',
        quantity: String(r?.quantity ?? 1),
        children: String(r?.children ?? 0),
        private: r?.private ?? false,
        unit_amount: r?.unitAmount ?? '',
        notes: r?.notes ?? '',
    });
    const facility = facilities.find(
        (x) => x.id === (r?.facilityId ?? f.data.facility_id),
    );
    return (
        <Editor
            title={r ? 'Change booking' : 'Book a facility or activity'}
            pending={f.processing}
            errors={f.errors}
            refusal={f.refusal}
            save={() =>
                f.send(
                    r
                        ? api.facilityBookings.update([code, event.id, r.id])
                        : api.facilityBookings.store([code, event.id]),
                    () => {
                        if (!r) f.reset();
                        saved();
                    },
                )
            }
        >
            {!r && (
                <Pick
                    label="Facility"
                    options={facilities.filter((x) => x.active)}
                    value={f.data.facility_id ?? ''}
                    onChange={(v) =>
                        f.setData({
                            ...f.data,
                            facility_id: Number(v),
                            private: false,
                            unit_amount: '',
                        })
                    }
                />
            )}
            <label>
                Date
                <Input
                    type="date"
                    min={event.startsOn}
                    max={event.endsOn}
                    required
                    value={f.data.booking_date}
                    onChange={(e) => f.setData('booking_date', e.target.value)}
                />
            </label>
            <label>
                Start
                <Input
                    type="time"
                    required
                    value={f.data.starts_at}
                    onChange={(e) => f.setData('starts_at', e.target.value)}
                />
            </label>
            <label>
                End
                <Input
                    type="time"
                    required
                    value={f.data.ends_at}
                    onChange={(e) => f.setData('ends_at', e.target.value)}
                />
            </label>
            <label>
                Quantity · capacity {facility?.capacity}
                <Input
                    type="number"
                    min="1"
                    required
                    value={f.data.quantity}
                    onChange={(e) => f.setData('quantity', e.target.value)}
                />
            </label>
            <label>
                Children
                <Input
                    type="number"
                    min="0"
                    value={f.data.children}
                    onChange={(e) => f.setData('children', e.target.value)}
                />
            </label>
            {(facility?.privateAmount || f.data.private) && (
                <label>
                    <input
                        type="checkbox"
                        checked={f.data.private}
                        onChange={(e) =>
                            f.setData({
                                ...f.data,
                                private: e.target.checked,
                                // Blank lets the server use the list price for the new choice.
                                unit_amount: '',
                            })
                        }
                    />{' '}
                    Private
                </label>
            )}
            <label>
                Unit price
                <Input
                    inputMode="decimal"
                    placeholder={
                        (f.data.private
                            ? facility?.privateAmount
                            : facility?.defaultAmount) ?? 'Manual'
                    }
                    value={f.data.unit_amount}
                    onChange={(e) => f.setData('unit_amount', e.target.value)}
                />
            </label>
            <label>
                Notes
                <Input
                    value={f.data.notes}
                    onChange={(e) => f.setData('notes', e.target.value)}
                />
            </label>
        </Editor>
    );
}
