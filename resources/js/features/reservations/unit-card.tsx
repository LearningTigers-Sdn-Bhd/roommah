import { router } from '@inertiajs/react';
import { Sparkles, Trash2 } from 'lucide-react';
import { autoAssign } from '@/actions/App/Http/Controllers/FrontDesk/UnitAssignmentController';
import { DateText } from '@/components/app/date-text';
import { MoneyText } from '@/components/app/money-text';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import type { Detail, Unit } from '@/features/reservations/detail-access';
import { ReservationStatus } from '@/features/reservations/reservation-status';
import { StayLink } from '@/components/app/stay-link';

export type UnitCardAction =
    | { mode: 'party' | 'price' | 'add_on'; unit: Unit }
    | { mode: 'cancel' | 'no_show' | 'reinstate' | 'remove'; unit: Unit }
    | { mode: 'remove_addon'; unit: Unit; addOnId: number; name: string };

export function UnitCard({
    detail,
    unit,
    canRemoveUnit,
    onAction,
}: {
    detail: Detail;
    unit: Unit;
    canRemoveUnit: boolean;
    onAction: (action: UnitCardAction) => void;
}) {
    const { manage, price, options, params, money } = detail;
    const open = unit.status === 'confirmed' || unit.status === 'checked_in';

    return (
        <Card className="min-w-0 gap-4 p-4 text-sm">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h3 className="text-base font-semibold">
                            #{unit.id} · {unit.roomTypeName}
                        </h3>
                        <ReservationStatus status={unit.status} />
                        {unit.assignedLabel && (
                            <span className="rounded bg-muted px-2 py-0.5 text-xs font-medium">
                                Room {unit.assignedLabel}
                            </span>
                        )}
                    </div>
                    <p className="text-muted-foreground">
                        {unit.ratePlanName} ·{' '}
                        <DateText value={unit.arrivalDate} /> –{' '}
                        <DateText value={unit.departureDate} /> · {unit.adults}{' '}
                        {unit.adults === 1 ? 'adult' : 'adults'}
                        {unit.children > 0 &&
                            `, ${unit.children} ${unit.children === 1 ? 'child' : 'children'}`}
                    </p>
                </div>
                <div className="text-right">
                    <p className="font-semibold">
                        <MoneyText amount={unit.unitTotal} {...money} />
                    </p>
                    <p className="text-xs text-muted-foreground">
                        {unit.nights.length}{' '}
                        {unit.nights.length === 1 ? 'night' : 'nights'}
                    </p>
                </div>
            </div>

            {open && (
                <StayLink reservation={params.reservation} unit={unit.id} />
            )}
            {unit.nights.length > 0 && (
                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-left text-xs">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-3 py-2 font-medium">Date</th>
                                <th className="px-3 py-2 font-medium">
                                    Assigned
                                </th>
                                <th className="px-3 py-2 font-medium">
                                    Status
                                </th>
                                <th className="px-3 py-2 text-right font-medium">
                                    Amount
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {unit.nights.map((night) => (
                                <tr key={night.id}>
                                    <td className="px-3 py-2 tabular-nums">
                                        <DateText value={night.date} />
                                    </td>
                                    <td className="px-3 py-2">
                                        {night.roomNumber ??
                                            night.bedLabel ??
                                            'Unassigned'}
                                    </td>
                                    <td className="px-3 py-2 text-muted-foreground">
                                        {night.isPosted
                                            ? 'Posted'
                                            : 'Scheduled'}
                                    </td>
                                    <td className="px-3 py-2 text-right tabular-nums">
                                        <MoneyText
                                            amount={night.amount}
                                            {...money}
                                        />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {unit.addOns.length > 0 && (
                <div className="space-y-2 border-t pt-3">
                    <h4 className="font-medium">Scheduled add-ons</h4>
                    <ul className="divide-y">
                        {unit.addOns.map((addOn) => (
                            <li
                                key={addOn.id}
                                className="flex flex-wrap items-center justify-between gap-2 py-2 first:pt-0 last:pb-0"
                            >
                                <div>
                                    <span className="font-medium">
                                        {addOn.chargeItemName}
                                    </span>{' '}
                                    <span className="text-muted-foreground">
                                        × {addOn.quantity}
                                        {addOn.serviceDate && (
                                            <>
                                                {' · '}
                                                <DateText
                                                    value={addOn.serviceDate}
                                                />
                                            </>
                                        )}
                                        {addOn.isPosted
                                            ? ' · Posted'
                                            : ' · Scheduled'}
                                    </span>
                                </div>
                                <div className="flex items-center gap-2">
                                    <MoneyText
                                        amount={addOn.lineTotal}
                                        {...money}
                                    />
                                    {manage && !addOn.isPosted && (
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={`Remove ${addOn.chargeItemName}`}
                                            onClick={() =>
                                                onAction({
                                                    mode: 'remove_addon',
                                                    unit,
                                                    addOnId: addOn.id,
                                                    name: addOn.chargeItemName,
                                                })
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            <div className="flex flex-wrap gap-2 border-t pt-3">
                {manage && open && !unit.assignedLabel && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            router.post(
                                autoAssign.url({ ...params, unit: unit.id }),
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        <Sparkles />
                        Auto-assign room
                    </Button>
                )}
                {manage && open && (
                    <>
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => onAction({ mode: 'party', unit })}
                        >
                            Edit party
                        </Button>
                        {options && options.chargeItems.length > 0 && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    onAction({ mode: 'add_on', unit })
                                }
                            >
                                Add add-on
                            </Button>
                        )}
                    </>
                )}
                {price && open && unit.nights.length > 0 && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => onAction({ mode: 'price', unit })}
                    >
                        Change rate
                    </Button>
                )}
                {manage && unit.status === 'confirmed' && (
                    <>
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => onAction({ mode: 'cancel', unit })}
                        >
                            Cancel stay
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => onAction({ mode: 'no_show', unit })}
                        >
                            No-show
                        </Button>
                        {canRemoveUnit && (
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() =>
                                    onAction({ mode: 'remove', unit })
                                }
                            >
                                Remove unit
                            </Button>
                        )}
                    </>
                )}
                {manage &&
                    (unit.status === 'cancelled' ||
                        unit.status === 'no_show') && (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                onAction({ mode: 'reinstate', unit })
                            }
                        >
                            Reinstate stay
                        </Button>
                    )}
            </div>
        </Card>
    );
}
