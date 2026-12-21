import { differenceInCalendarDays, format, parseISO } from 'date-fns';
import { usePage } from '@inertiajs/react';
import { useState, useEffect } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
} from '@/components/ui/dialog';
import { useGuestRequest } from '@/hooks/use-guest-request';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import {
    dates as changeDates,
    datesPreview,
} from '@/routes/reservations/units';
import { dateLabel, shift } from './board';
import type { projectStays } from './timeline-bars';

type Bar = ReturnType<typeof projectStays>[number];
type Plan = {
    refusal: string | null;
    fingerprint: string;
    previousTotal: string;
    newTotal: string;
    restricted: boolean;
    overCapacity: boolean;
};
type Range = { arrival_date: string; departure_date: string };

export function StayEdges({
    bar,
    dates,
    today,
    currency,
    compact,
}: {
    bar: Bar;
    dates: string[];
    today: string;
    currency: string;
    compact: boolean;
}) {
    const { stay, left, right, lane } = bar;
    const { arrival_date: arrival, departure_date: departure } = stay;
    const [drag, setDrag] = useState<{
        start: boolean;
        x: number;
        width: number;
        index: number;
    } | null>(null);
    const [proposal, setProposal] = useState<Range | null>(null);
    const first = dates.findIndex((d) => d >= today);
    const startIndex = dates.indexOf(arrival);
    const endIndex = dates.indexOf(departure);
    const canStart =
        stay.status === 'confirmed' &&
        !bar.before &&
        left === 2 * startIndex + 1;
    const canEnd = !bar.after && right === 2 * endIndex + 1;
    // Keep a resized segment inside the visible dates and on its own side of a room change.
    const earliestDeparture = Math.max(
        left === 0 ? 0 : Math.floor(left / 2) + 1,
        first + (stay.status === 'confirmed' ? 1 : 0),
    );
    const latestArrival = Math.floor((right - 2) / 2);
    function indexAt(x: number) {
        if (!drag) return -1;
        const offset = Math.round((x - drag.x) / drag.width);
        const min = drag.start ? first : earliestDeparture;
        const max = drag.start ? latestArrival : dates.length;
        if (max < min || !offset) return drag.start ? startIndex : endIndex;
        return Math.max(
            min,
            Math.min(max, (drag.start ? startIndex : endIndex) + offset),
        );
    }
    function preview(index: number) {
        if (
            !drag ||
            index < 0 ||
            index === (drag.start ? startIndex : endIndex)
        )
            return;
        const date = dates[index] ?? shift(dates[dates.length - 1], 1);
        const range = {
            arrival_date: drag.start ? date : arrival,
            departure_date: drag.start ? departure : date,
        };
        setProposal(range);
    }
    const resizing = !!drag;
    useEffect(() => {
        if (!resizing) return;
        function cancel(event: KeyboardEvent) {
            if (event.key === 'Escape') setDrag(null);
        }
        window.addEventListener('keydown', cancel);
        return () => window.removeEventListener('keydown', cancel);
    }, [resizing]);
    if (first < 0 || (!canStart && !canEnd)) return null;
    const edge = drag ? drag.index * 2 + 1 : 0;
    return (
        <>
            <div
                className={
                    'pointer-events-none relative mx-0.5 hidden self-center md:block ' +
                    (compact ? 'h-7' : 'h-9')
                }
                style={{
                    gridRow: lane + 1,
                    gridColumn: left + 1 + ' / ' + (right + 1),
                }}
            >
                {[true, false].map(
                    (start) =>
                        (start ? canStart : canEnd) && (
                            <span
                                key={String(start)}
                                aria-hidden
                                title={
                                    start
                                        ? 'Drag to change arrival'
                                        : 'Drag to change departure'
                                }
                                className={
                                    'pointer-events-auto absolute inset-y-0 z-1 flex w-2 cursor-ew-resize touch-none items-center justify-center rounded-sm text-slate-900/30 hover:bg-black/10 hover:text-slate-900 ' +
                                    (start ? 'left-0' : 'right-0')
                                }
                                onPointerDown={(e) => {
                                    if (e.button !== 0 || !e.isPrimary) return;
                                    e.preventDefault();
                                    e.currentTarget.setPointerCapture(
                                        e.pointerId,
                                    );
                                    const grid =
                                        e.currentTarget.parentElement!
                                            .parentElement!;
                                    setDrag({
                                        start,
                                        x: e.clientX,
                                        width:
                                            grid.getBoundingClientRect().width /
                                            dates.length,
                                        index: start ? startIndex : endIndex,
                                    });
                                }}
                                onPointerMove={(e) => {
                                    if (
                                        drag &&
                                        e.currentTarget.hasPointerCapture(
                                            e.pointerId,
                                        )
                                    )
                                        setDrag({
                                            ...drag,
                                            index: indexAt(e.clientX),
                                        });
                                }}
                                onLostPointerCapture={() => setDrag(null)}
                                onPointerUp={(e) => {
                                    if (
                                        drag &&
                                        Math.abs(e.clientX - drag.x) >= 4
                                    )
                                        preview(indexAt(e.clientX));
                                    setDrag(null);
                                }}
                            >
                                <span className="h-3 w-[3px] border-x border-current" />
                            </span>
                        ),
                )}
            </div>
            {drag && (
                <div
                    className="pointer-events-none z-2 mx-0.5 flex items-center justify-center overflow-hidden rounded border-2 border-dashed border-primary bg-accent text-xs font-semibold whitespace-nowrap text-accent-foreground"
                    style={{
                        gridRow: lane + 1,
                        gridColumn:
                            (drag.start ? edge : left) +
                            1 +
                            ' / ' +
                            (drag.start
                                ? right + 1
                                : Math.min(edge, dates.length * 2) + 1),
                    }}
                >
                    {dateLabel(
                        dates[drag.index] ?? shift(dates[dates.length - 1], 1),
                    )}
                </div>
            )}
            {proposal && (
                <DateChange
                    stay={stay}
                    proposal={proposal}
                    close={() => setProposal(null)}
                    currency={currency}
                />
            )}
        </>
    );
}
function stayPeriod(start: string, end: string) {
    const from = parseISO(start),
        to = parseISO(end);
    const nights = differenceInCalendarDays(to, from);
    return (
        format(
            from,
            start.slice(0, 4) === end.slice(0, 4) ? 'd MMM' : 'd MMM yyyy',
        ) +
        ' – ' +
        format(to, 'd MMM yyyy') +
        ' · ' +
        nights +
        (nights === 1 ? ' night' : ' nights')
    );
}
function DateChange({
    stay,
    proposal,
    close,
    currency,
}: {
    stay: Bar['stay'];
    proposal: Range;
    close: () => void;
    currency: string;
}) {
    const code = usePage().props.currentProperty!.code;
    const ids: [string, number, number] = [
        code,
        stay.reservation_id,
        stay.unit_id,
    ];

    const { arrival_date: arrival, departure_date: departure } = stay;
    const [plan, setPlan] = useState<Plan>();
    const { send, message, pending } = useGuestRequest();
    const form = useRefusableForm({ ...proposal, expected_fingerprint: '' });
    const { setData } = form;
    useEffect(() => {
        void send<Plan>(
            datesPreview([code, stay.reservation_id, stay.unit_id]),
            proposal,
        ).then((result) => {
            if (result) {
                setPlan(result);
                setData('expected_fingerprint', result.fingerprint);
            }
        });
    }, [send, proposal, code, stay.reservation_id, stay.unit_id, setData]);
    const blocked =
        !plan?.fingerprint ||
        plan.refusal ||
        plan.restricted ||
        plan.overCapacity;
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) close();
            }}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Change dates</DialogTitle>
                    <DialogDescription>
                        {[stay.guest_name, stay.reference]
                            .filter(Boolean)
                            .join(' | ')}
                    </DialogDescription>
                </DialogHeader>
                <div className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-3 text-sm tabular-nums">
                    <span className="text-muted-foreground">Current stay</span>
                    <span>{stayPeriod(arrival, departure)}</span>
                    <span>New stay</span>
                    <strong>
                        {stayPeriod(
                            proposal.arrival_date,
                            proposal.departure_date,
                        )}
                    </strong>
                    {plan && !blocked && (
                        <>
                            <span>Stay total</span>
                            <span>
                                {currency} {plan.previousTotal} → {currency}{' '}
                                {plan.newTotal}
                            </span>
                        </>
                    )}
                </div>
                {pending ? (
                    <p role="status">Checking availability and rates…</p>
                ) : blocked ? (
                    <p role="alert">
                        {message ||
                            'These dates are unavailable or restricted. Choose different dates or review the reservation.'}
                    </p>
                ) : null}
                {Object.values(form.errors).map((error, i) => (
                    <p key={i} role="alert">
                        {String(error)}
                    </p>
                ))}
                {form.refusal && <p role="alert">{form.refusal}</p>}
                <DialogFooter>
                    <Button
                        variant="outline"
                        disabled={form.processing}
                        onClick={close}
                    >
                        Cancel
                    </Button>
                    <Button
                        disabled={!!blocked || pending || form.processing}
                        onClick={() => form.send(changeDates(ids), close)}
                    >
                        Confirm dates
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
