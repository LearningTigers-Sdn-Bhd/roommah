import { useState } from 'react';
import { DateText } from '@/components/app/date-text';
import { MoneyInput } from '@/components/app/money-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type {
    CalendarCell,
    CalendarPlanRow,
    QueuedCellChange,
} from '@/features/rates/rate-calendar-row';

export function RateCellDialog({
    roomTypeId,
    roomTypeName,
    plan,
    cell,
    existing,
    currency,
    decimals,
    onApply,
    onClose,
}: {
    roomTypeId: number;
    roomTypeName: string;
    plan: CalendarPlanRow;
    cell: CalendarCell;
    existing?: QueuedCellChange;
    currency: string;
    decimals: number;
    onApply: (change: QueuedCellChange) => void;
    onClose: () => void;
}) {
    const [amount, setAmount] = useState(
        existing ? (existing.amount ?? '') : (cell.amount ?? ''),
    );
    const [minStay, setMinStay] = useState(
        String(existing ? (existing.min_stay ?? '') : (cell.minStay ?? '')),
    );
    const [maxStay, setMaxStay] = useState(
        String(existing ? (existing.max_stay ?? '') : (cell.maxStay ?? '')),
    );
    const [cta, setCta] = useState(
        existing ? existing.closed_to_arrival : cell.closedToArrival,
    );
    const [ctd, setCtd] = useState(
        existing ? existing.closed_to_departure : cell.closedToDeparture,
    );
    const [stopSell, setStopSell] = useState(
        existing ? existing.stop_sell : cell.stopSell,
    );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {plan.name} · {roomTypeName}
                    </DialogTitle>
                    <DialogDescription>
                        <DateText value={cell.date} />
                        {plan.derived &&
                            ' · Derived plan: only restrictions can be edited directly.'}
                    </DialogDescription>
                </DialogHeader>
                <div className="grid gap-4 text-sm">
                    {!plan.derived && (
                        <Field>
                            <FieldLabel htmlFor="cell_amount">
                                Nightly rate
                            </FieldLabel>
                            <MoneyInput
                                id="cell_amount"
                                currency={currency}
                                decimals={decimals}
                                value={amount}
                                onValueChange={setAmount}
                            />
                        </Field>
                    )}
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field>
                            <FieldLabel htmlFor="cell_min">Min stay</FieldLabel>
                            <Input
                                id="cell_min"
                                type="number"
                                min={1}
                                max={365}
                                value={minStay}
                                onChange={(e) => setMinStay(e.target.value)}
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="cell_max">Max stay</FieldLabel>
                            <Input
                                id="cell_max"
                                type="number"
                                min={1}
                                max={365}
                                value={maxStay}
                                onChange={(e) => setMaxStay(e.target.value)}
                            />
                        </Field>
                    </div>
                    <div className="flex flex-wrap gap-4">
                        <Label
                            htmlFor="cell_cta"
                            className="flex items-center gap-2 font-normal"
                        >
                            <Checkbox
                                id="cell_cta"
                                checked={cta}
                                onCheckedChange={(on) => setCta(on === true)}
                            />
                            CTA
                        </Label>
                        <Label
                            htmlFor="cell_ctd"
                            className="flex items-center gap-2 font-normal"
                        >
                            <Checkbox
                                id="cell_ctd"
                                checked={ctd}
                                onCheckedChange={(on) => setCtd(on === true)}
                            />
                            CTD
                        </Label>
                        <Label
                            htmlFor="cell_ss"
                            className="flex items-center gap-2 font-normal"
                        >
                            <Checkbox
                                id="cell_ss"
                                checked={stopSell}
                                onCheckedChange={(on) =>
                                    setStopSell(on === true)
                                }
                            />
                            Stop sell
                        </Label>
                    </div>
                </div>
                <DialogFooter>
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button
                        onClick={() => {
                            onApply({
                                rate_plan_id: plan.id,
                                room_type_id: roomTypeId,
                                date: cell.date,
                                amount: plan.derived ? null : amount || null,
                                min_stay: minStay ? Number(minStay) : null,
                                max_stay: maxStay ? Number(maxStay) : null,
                                closed_to_arrival: cta,
                                closed_to_departure: ctd,
                                stop_sell: stopSell,
                            });
                            onClose();
                        }}
                    >
                        Queue change
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
