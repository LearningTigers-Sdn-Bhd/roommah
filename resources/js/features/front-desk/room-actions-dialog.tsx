import { Link, usePage } from '@inertiajs/react';
import { addDays, differenceInCalendarDays, format, parseISO } from 'date-fns';
import {
    ArrowLeft,
    Ban,
    BedDouble,
    CalendarPlus,
    ChevronRight,
    Moon,
    Wrench,
    House,
    CircleAlert,
    Ellipsis,
    CalendarDays,
} from 'lucide-react';
import { useState } from 'react';
import { DatePicker } from '@/components/app/date-picker';
import type { EnumOption } from '@/components/app/enum-select';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { newMethod } from '@/routes/reservations';
import { store } from '@/routes/rooms/room-blocks';
import type { BoardProps } from './board';
import type { StayViewRoom } from './front-desk-types';

const icons: Record<string, typeof Wrench> = {
    maintenance: Wrench,
    owner_use: House,
    out_of_order: CircleAlert,
};
type Props = {
    room: StayViewRoom;
    label: string;
    date: string;
    end: string;
    permissions: BoardProps['permissions'];
    reasons: EnumOption[];
    close: () => void;
};
export function RoomActionsDialog({
    room,
    label,
    date,
    end,
    permissions,
    reasons,
    close,
}: Props) {
    const { currentProperty, businessDate } = usePage().props;
    const code = currentProperty!.code;
    const canBook =
        permissions.can_manage_reservations && date >= (businessDate ?? date);
    const [blocking, setBlocking] = useState(!canBook);
    const [discard, setDiscard] = useState<'back' | 'close' | null>(null);
    const form = useRefusableForm({
        room_ids: [room.room_id],
        bed_id: room.bed_id,
        starts_on: date,
        ends_on: end,
        reason: '',
        notes: '',
    });
    const start = parseISO(date);
    const after = addDays(parseISO(end), 1);
    const nights = differenceInCalendarDays(after, start);
    const requiresNotes = form.data.reason === 'other';
    const ready =
        !!form.data.reason &&
        (!requiresNotes || !!form.data.notes.trim()) &&
        form.data.ends_on >= date;
    function back() {
        form.reset();
        form.clearErrors();
        setBlocking(false);
    }
    function dismiss() {
        if (form.processing) return;
        if (form.isDirty) setDiscard('close');
        else close();
    }
    if (!canBook && !permissions.can_block_rooms) return null;
    return (
        <>
            <Dialog
                open
                onOpenChange={(open) => {
                    if (!open) dismiss();
                }}
            >
                <DialogContent className="max-h-[92dvh] gap-0 overflow-y-auto rounded-2xl border-border p-0 sm:max-w-[26rem]">
                    <div className="flex items-center gap-3 border-b bg-primary/[.035] py-4 pr-14 pl-5">
                        <BedDouble
                            aria-hidden
                            className="size-6 shrink-0 text-primary"
                        />
                        <div className="min-w-0">
                            <DialogTitle className="text-lg tracking-tight wrap-anywhere">
                                {blocking ? 'Block room' : 'Room'} {label}
                            </DialogTitle>
                            <DialogDescription className="text-sm wrap-anywhere">
                                {room.room_type_name}
                            </DialogDescription>
                        </div>
                    </div>
                    {!blocking ? (
                        <div className="grid gap-2.5 px-5 py-4">
                            <div className="mb-1 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-muted px-3 py-2.5 text-sm">
                                <span className="flex items-center gap-2 font-medium tabular-nums">
                                    <CalendarDays className="size-4 text-muted-foreground" />
                                    {format(
                                        start,
                                        start.getFullYear() ===
                                            after.getFullYear()
                                            ? 'd MMM'
                                            : 'd MMM yyyy',
                                    )}{' '}
                                    – {format(after, 'd MMM yyyy')}
                                </span>
                                <span className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                    <Moon className="size-3.5" />
                                    {nights} {nights === 1 ? 'night' : 'nights'}
                                </span>
                            </div>
                            <Button
                                asChild
                                variant="outline"
                                className="h-auto w-full justify-start gap-3 rounded-xl px-3 py-2.5 text-left hover:border-primary/50"
                            >
                                <Link
                                    href={newMethod(code, {
                                        query: {
                                            arrival: date,
                                            departure: format(
                                                after,
                                                'yyyy-MM-dd',
                                            ),
                                            room_type: room.room_type_id,
                                        },
                                    })}
                                >
                                    <span className="grid size-9 place-items-center rounded-lg bg-primary text-primary-foreground">
                                        <CalendarPlus className="size-4.5" />
                                    </span>
                                    New reservation
                                    <ChevronRight className="ml-auto text-muted-foreground" />
                                </Link>
                            </Button>
                            {permissions.can_block_rooms && (
                                <Button
                                    variant="outline"
                                    className="h-auto w-full justify-start gap-3 rounded-xl px-3 py-2.5 hover:border-primary/50"
                                    onClick={() => setBlocking(true)}
                                >
                                    <span className="grid size-9 place-items-center rounded-lg bg-muted text-primary">
                                        <Ban className="size-4.5" />
                                    </span>
                                    Block room
                                    <ChevronRight className="ml-auto text-muted-foreground" />
                                </Button>
                            )}
                        </div>
                    ) : (
                        <form
                            className="grid gap-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                if (ready && !form.processing)
                                    form.send(store(code), close);
                            }}
                        >
                            <div className="grid gap-4 px-5 pt-4">
                                <div className="rounded-xl bg-muted p-3">
                                    <div className="grid grid-cols-2 items-center gap-2 text-sm">
                                        <div className="grid gap-1">
                                            <span className="text-xs text-muted-foreground">
                                                First blocked day
                                            </span>
                                            <time
                                                dateTime={date}
                                                className="flex h-9 items-center font-medium"
                                            >
                                                {format(start, 'd MMM yyyy')}
                                            </time>
                                        </div>
                                        <div className="grid gap-1">
                                            <span className="text-xs text-muted-foreground">
                                                Last blocked day
                                            </span>
                                            <DatePicker
                                                label="Last blocked day"
                                                minimum={date}
                                                businessDate={
                                                    businessDate ?? date
                                                }
                                                value={form.data.ends_on}
                                                disabled={form.processing}
                                                className="w-full gap-1 px-1 text-xs sm:text-sm"
                                                onValueChange={(d) => {
                                                    form.setData(
                                                        'ends_on',
                                                        d ?? date,
                                                    );
                                                    form.clearErrors('ends_on');
                                                }}
                                            />
                                        </div>
                                    </div>
                                    <p
                                        aria-live="polite"
                                        className="mt-2 border-t border-border pt-2 text-xs text-muted-foreground"
                                    >
                                        Unblocked from{' '}
                                        <strong className="font-medium text-foreground">
                                            {format(
                                                addDays(
                                                    parseISO(form.data.ends_on),
                                                    1,
                                                ),
                                                'EEE, d MMM yyyy',
                                            )}
                                        </strong>
                                    </p>
                                </div>
                                <fieldset
                                    className="grid grid-cols-2 gap-2"
                                    disabled={form.processing}
                                >
                                    <legend className="mb-2 text-sm font-medium">
                                        Reason
                                    </legend>
                                    {reasons.map(({ value, label }) => {
                                        const Icon = icons[value] ?? Ellipsis;
                                        return (
                                            <label
                                                key={value}
                                                className="flex cursor-pointer items-center gap-2 rounded-lg border border-input px-2.5 py-2.5 text-sm has-checked:border-primary has-checked:bg-primary/5 has-checked:text-primary has-focus-visible:ring-2 has-focus-visible:ring-ring"
                                            >
                                                <input
                                                    className="sr-only"
                                                    type="radio"
                                                    name="reason"
                                                    checked={
                                                        form.data.reason ===
                                                        value
                                                    }
                                                    value={value}
                                                    onChange={() => {
                                                        form.setData(
                                                            'reason',
                                                            value,
                                                        );
                                                        form.clearErrors(
                                                            'reason',
                                                            'notes',
                                                        );
                                                    }}
                                                />
                                                <Icon className="size-4 shrink-0" />
                                                {label}
                                            </label>
                                        );
                                    })}
                                </fieldset>
                                <label className="grid gap-1.5 text-sm font-medium">
                                    <span>
                                        Notes{' '}
                                        <span className="font-normal text-muted-foreground">
                                            {requiresNotes
                                                ? '(required)'
                                                : '(optional)'}
                                        </span>
                                    </span>
                                    <Textarea
                                        rows={2}
                                        maxLength={500}
                                        disabled={form.processing}
                                        required={requiresNotes}
                                        className="min-h-16 resize-y font-normal"
                                        placeholder={
                                            requiresNotes
                                                ? 'Explain why this room needs to be blocked'
                                                : 'Add details for the front desk'
                                        }
                                        value={form.data.notes}
                                        onChange={(e) => {
                                            form.setData(
                                                'notes',
                                                e.target.value,
                                            );
                                            form.clearErrors('notes');
                                        }}
                                    />
                                </label>
                                {Object.values(form.errors).map((err, i) => (
                                    <p
                                        key={i}
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {err}
                                    </p>
                                ))}
                                {form.refusal && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {form.refusal}
                                    </p>
                                )}
                            </div>
                            <div className="flex items-center justify-between gap-2 border-t border-border bg-primary/[.035] px-5 py-3.5">
                                <Button
                                    variant="ghost"
                                    type="button"
                                    disabled={form.processing}
                                    onClick={() => {
                                        if (!canBook) dismiss();
                                        else if (form.isDirty)
                                            setDiscard('back');
                                        else back();
                                    }}
                                >
                                    {canBook ? (
                                        <>
                                            <ArrowLeft />
                                            Back
                                        </>
                                    ) : (
                                        'Cancel'
                                    )}
                                </Button>
                                <Button
                                    disabled={!ready || form.processing}
                                    type="submit"
                                >
                                    <Ban />
                                    {form.processing
                                        ? 'Blocking…'
                                        : 'Block room'}
                                </Button>
                            </div>
                        </form>
                    )}
                </DialogContent>
            </Dialog>
            <UnsavedChangesDialog
                open={!!discard}
                onOpenChange={(v) => {
                    if (!v) setDiscard(null);
                }}
                onDiscard={() => {
                    if (discard === 'back') back();
                    else close();
                    setDiscard(null);
                }}
            />
        </>
    );
}
