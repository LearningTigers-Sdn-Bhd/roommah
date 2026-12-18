import { useState } from 'react';
import { differenceInCalendarDays, parseISO } from 'date-fns';
import { RoomFormDialog } from '@/features/rooms/room-form-dialog';
import { DateRangePicker } from '@/components/app/date-range-picker';
import { EnumSelect } from '@/components/app/enum-select';
import { Textarea } from '@/components/ui/textarea';
import { ArrowRightLeft, TriangleAlert } from 'lucide-react';
import { DateText } from '@/components/app/date-text';
import InputError from '@/components/app/input-error';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { moveStay } from '@/routes/reservations/units';
import { roomName, shift } from './board';
import type {
    StayViewRoom as Room,
    StayViewStay as Stay,
} from './front-desk-types';
export type Move = { stay: Stay; room: Room; arrival: string };
export function MoveStay({
    property,
    move,
    rooms,
    today,
    close,
}: {
    property: string;
    move: Move;
    rooms: Room[];
    today: string;
    close: () => void;
}) {
    const { stay, room, arrival } = move;
    const [target, setTarget] = useState(room);
    const nights = differenceInCalendarDays(
        parseISO(stay.departure_date),
        parseISO(stay.arrival_date),
    );
    const form = useRefusableForm({
        arrival_date: arrival,
        departure_date: shift(arrival, nights),
        room_id: room.bed_id ? null : room.room_id,
        bed_id: room.bed_id,
        reason: '',
    });
    const current = [
        ...new Set(
            stay.segments.map((segment) => {
                const assigned = rooms.find(
                    (r) => r.row_key === segment.row_key,
                );
                return assigned
                    ? 'Room ' + roomName(assigned)
                    : segment.row_key.startsWith('unassigned-')
                      ? 'Unassigned'
                      : 'Unknown room';
            }),
        ),
    ];
    const { arrival_date: from, departure_date: to } = form.data;
    const validDates = !!from && !!to && from < to;
    const datesChanged =
        from !== stay.arrival_date || to !== stay.departure_date;
    const duration = validDates
        ? differenceInCalendarDays(parseISO(to), parseISO(from))
        : 0;
    const {
        room_id,
        bed_id,
        arrival_date,
        departure_date,
        reason,
        ...otherErrors
    } = form.errors;
    return (
        <RoomFormDialog
            title="Move stay"
            icon={<ArrowRightLeft />}
            description={
                <span className="flex flex-wrap items-center gap-y-1">
                    {stay.guest_name && (
                        <span className="mr-2 border-r border-foreground/20 pr-2 font-medium text-foreground">
                            {stay.guest_name}
                        </span>
                    )}
                    <span className="mr-2 border-r border-foreground/20 pr-2 tabular-nums">
                        {stay.reference}
                    </span>
                    <span>{room.room_type_name}</span>
                </span>
            }
            label="Confirm move"
            form={form}
            onClose={close}
            onSave={() =>
                validDates &&
                form.send(
                    moveStay([property, stay.reservation_id, stay.unit_id]),
                    close,
                )
            }
        >
            <section
                aria-label="Current stay"
                className="rounded-lg border bg-muted/40 px-3 py-3 text-sm"
            >
                <h3 className="mb-1 text-xs font-medium text-muted-foreground">
                    Current stay
                </h3>
                <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                    <strong className="font-semibold">
                        {current.length
                            ? current.join(' → ')
                            : 'Assignment unavailable'}
                    </strong>
                    <span>
                        <DateText value={stay.arrival_date} /> –{' '}
                        <DateText value={stay.departure_date} /> · {nights}{' '}
                        {nights === 1 ? 'night' : 'nights'}
                    </span>
                </div>
            </section>
            <div className="grid min-w-0 gap-4 sm:grid-cols-[minmax(0,1fr)_minmax(17rem,1.55fr)]">
                <div className="grid min-w-0 content-start gap-1.5 text-sm">
                    <span className="font-medium">New room or bed</span>
                    <EnumSelect
                        aria-label="New room or bed"
                        aria-invalid={!!(room_id || bed_id)}
                        value={target.row_key}
                        options={rooms
                            .filter((r) => r.room_type_id === stay.room_type_id)
                            .map((r) => ({
                                value: r.row_key,
                                label: roomName(r),
                            }))}
                        onValueChange={(v) => {
                            const r = rooms.find((x) => x.row_key === v);
                            if (r) {
                                setTarget(r);
                                form.setData({
                                    ...form.data,
                                    room_id: r.bed_id ? null : r.room_id,
                                    bed_id: r.bed_id,
                                });
                            }
                        }}
                    />
                    <InputError message={room_id ?? bed_id} role="alert" />
                </div>
                <div className="grid min-w-0 content-start gap-1.5 text-sm [&>button]:w-full">
                    <div className="flex items-center justify-between gap-1 font-medium">
                        Arrival and departure
                        {validDates && (
                            <span className="text-xs font-normal text-muted-foreground">
                                {duration} {duration === 1 ? 'night' : 'nights'}
                            </span>
                        )}
                    </div>
                    <DateRangePicker
                        label="Arrival and departure"
                        businessDate={today}
                        value={from ? { from, to: to || null } : null}
                        onValueChange={(range) =>
                            form.setData({
                                ...form.data,
                                arrival_date: range?.from ?? '',
                                departure_date: range?.to ?? '',
                            })
                        }
                    />
                    <InputError
                        message={
                            arrival_date ??
                            departure_date ??
                            (!validDates
                                ? 'Select a departure after arrival.'
                                : undefined)
                        }
                        role="alert"
                    />
                </div>
            </div>
            {validDates && datesChanged && (
                <p
                    role="status"
                    className="-mt-2 flex items-start gap-2 text-sm text-amber-800 dark:text-amber-300"
                >
                    <TriangleAlert
                        aria-hidden
                        className="mt-0.5 size-4 shrink-0"
                    />
                    Changing the dates may change the price of this stay.
                </p>
            )}
            <label className="grid gap-1.5 text-sm">
                <span className="font-medium">
                    Reason for moving{' '}
                    <span className="font-normal text-muted-foreground">
                        (optional)
                    </span>
                </span>
                <Textarea
                    maxLength={500}
                    aria-invalid={!!reason}
                    placeholder="e.g. Guest requested a quieter room"
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                />
                <InputError message={reason} role="alert" />
            </label>
            {Object.values(otherErrors).map((error, i) => (
                <InputError key={i} role="alert" message={String(error)} />
            ))}
        </RoomFormDialog>
    );
}
