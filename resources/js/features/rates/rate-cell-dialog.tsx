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
    maxAdults,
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
    maxAdults: number;
    roomTypeId: number;
    roomTypeName: string;
    plan: CalendarPlanRow;
    cell: CalendarCell;
    existing?: QueuedCellChange;
    currency: string;
    decimals: number;
    onApply: (change: QueuedCellChange | null) => void;
    onClose: () => void;
}) {
    const dayUse = plan.pricingBasis === 'day_use';
    const ownPrice =
        !dayUse && !plan.derived && plan.pricingBasis !== 'package';
    const [prices, setPrices] = useState<Record<number, string>>(() =>
        Object.fromEntries(
            (existing?.occupancy ?? cell.occupancy).map((o) => [
                o.adults,
                o.amount,
            ]),
        ),
    );
    const occupancy = Object.entries(prices)
        .filter(([, value]) => value.trim())
        .map(([adults, amount]) => ({ adults: Number(adults), amount }));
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

    const unchanged =
        (!ownPrice ||
            (amount === (cell.amount ?? '') &&
                occupancy.length === cell.occupancy.length &&
                occupancy.every(
                    (price, i) =>
                        price.amount === cell.occupancy[i].amount &&
                        price.adults === cell.occupancy[i].adults,
                ))) &&
        stopSell === cell.stopSell &&
        cta === cell.closedToArrival &&
        ctd === cell.closedToDeparture &&
        minStay === String(cell.minStay ?? '') &&
        maxStay === String(cell.maxStay ?? '');
    const error =
        ownPrice && !amount.trim() && (cell.amount !== null || occupancy.length)
            ? 'Enter a price. Use Stop sell to close this date.'
            : !dayUse && minStay && maxStay && Number(maxStay) < Number(minStay)
              ? 'Maximum nights must be at least the minimum.'
              : '';
    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {plan.name} · {roomTypeName}
                    </DialogTitle>
                    <DialogDescription>
                        <DateText value={cell.date} />
                        {plan.derived &&
                            ' · This plan follows another price. You can edit stay restrictions only.'}
                    </DialogDescription>
                </DialogHeader>
                <div className="grid gap-4 text-sm">
                    {dayUse && (
                        <div className="space-y-1 rounded-lg bg-muted p-3">
                            {cell.hours.map((h) => (
                                <p key={h.hours}>
                                    {h.hours} hours · {currency} {h.amount}
                                </p>
                            ))}
                            <p className="text-muted-foreground">
                                {!cell.hours.length && 'No hourly prices. '}
                                Use Bulk edit to change hourly prices.
                            </p>
                        </div>
                    )}
                    {plan.pricingBasis === 'package' && (
                        <p>
                            Whole stay ·{' '}
                            {cell.amount
                                ? `${currency} ${cell.amount}`
                                : 'No package price'}{' '}
                            · Edit prices in package settings.
                        </p>
                    )}
                    {ownPrice && (
                        <>
                            <Field>
                                <FieldLabel htmlFor="cell_amount">
                                    {plan.pricingBasis === 'per_guest'
                                        ? 'Nightly rate per guest'
                                        : plan.pricingBasis === 'per_bed'
                                          ? 'Nightly rate per bed'
                                          : 'Nightly rate'}
                                </FieldLabel>
                                <MoneyInput
                                    id="cell_amount"
                                    currency={currency}
                                    decimals={decimals}
                                    value={amount}
                                    onValueChange={setAmount}
                                />
                            </Field>
                            {(plan.pricingBasis !== 'per_bed' ||
                                occupancy.length > 0) && (
                                <details className="rounded-lg border p-3">
                                    <summary className="cursor-pointer font-medium">
                                        Prices by adult count (
                                        {occupancy.length})
                                    </summary>
                                    <div className="mt-3 grid grid-cols-2 gap-3">
                                        {Array.from(
                                            { length: maxAdults },
                                            (_, i) => i + 1,
                                        ).map((count) => (
                                            <Field key={count}>
                                                <FieldLabel
                                                    htmlFor={'adult-' + count}
                                                >
                                                    {count}{' '}
                                                    {count === 1
                                                        ? 'adult'
                                                        : 'adults'}
                                                </FieldLabel>
                                                <MoneyInput
                                                    id={'adult-' + count}
                                                    currency={currency}
                                                    decimals={decimals}
                                                    value={prices[count] ?? ''}
                                                    onValueChange={(value) =>
                                                        setPrices((prev) => ({
                                                            ...prev,
                                                            [count]: value,
                                                        }))
                                                    }
                                                />
                                            </Field>
                                        ))}
                                    </div>
                                </details>
                            )}
                        </>
                    )}
                    {!dayUse && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field>
                                <FieldLabel htmlFor="cell_min">
                                    Min nights
                                </FieldLabel>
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
                                <FieldLabel htmlFor="cell_max">
                                    Max nights
                                </FieldLabel>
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
                    )}
                    <div className="flex flex-wrap gap-4">
                        {!dayUse && (
                            <>
                                <Label
                                    htmlFor="cell_cta"
                                    className="flex items-center gap-2 font-normal"
                                >
                                    <Checkbox
                                        id="cell_cta"
                                        checked={cta}
                                        onCheckedChange={(on) =>
                                            setCta(on === true)
                                        }
                                    />
                                    No arrivals
                                </Label>
                                <Label
                                    htmlFor="cell_ctd"
                                    className="flex items-center gap-2 font-normal"
                                >
                                    <Checkbox
                                        id="cell_ctd"
                                        checked={ctd}
                                        onCheckedChange={(on) =>
                                            setCtd(on === true)
                                        }
                                    />
                                    No departures
                                </Label>
                            </>
                        )}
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
                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}
                <DialogFooter>
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button
                        disabled={Boolean(error) || (!existing && unchanged)}
                        onClick={() => {
                            onApply(
                                unchanged
                                    ? null
                                    : {
                                          rate_plan_id: plan.id,
                                          room_type_id: roomTypeId,
                                          date: cell.date,
                                          dayUse,
                                          occupancy,
                                          amount: ownPrice
                                              ? amount || null
                                              : null,
                                          min_stay: minStay
                                              ? Number(minStay)
                                              : null,
                                          max_stay: maxStay
                                              ? Number(maxStay)
                                              : null,
                                          closed_to_arrival: cta,
                                          closed_to_departure: ctd,
                                          stop_sell: stopSell,
                                      },
                            );
                            onClose();
                        }}
                    >
                        {existing && unchanged
                            ? 'Remove change'
                            : 'Apply to calendar'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
