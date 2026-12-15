import { Link, useForm } from '@inertiajs/react';
import { UserMinus, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { show as guestShow } from '@/routes/guests';
import {
    attach,
    detach,
} from '@/actions/App/Http/Controllers/Reservations/ReservationUnitGuestController';
import { EnumSelect } from '@/components/app/enum-select';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import type { Detail } from '@/features/reservations/detail-access';
import { DetailConfirm } from '@/features/reservations/detail-confirm';
import { DetailDialog } from '@/features/reservations/detail-dialog';
import { DetailField } from '@/features/reservations/detail-field';

type DetachTarget = {
    unitId: number;
    guestId: number;
    name: string;
};

export function DetailGuests({ detail }: { detail: Detail }) {
    const { page, guests: canViewGuests, manage, params } = detail;
    const [attaching, setAttaching] = useState(false);
    const [detaching, setDetaching] = useState<DetachTarget | null>(null);

    const openUnits = page.units.filter(
        (unit) => unit.status === 'confirmed' || unit.status === 'checked_in',
    );

    if (!canViewGuests) {
        return (
            <Card className="min-w-0 gap-3 p-4 text-sm">
                <h2 className="text-base font-semibold">Guests</h2>
                <p className="text-muted-foreground">
                    Guest details require guest view permission.
                </p>
            </Card>
        );
    }

    return (
        <Card className="min-w-0 gap-4 p-4 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-base font-semibold">Guests</h2>
                {manage && openUnits.length > 0 && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => setAttaching(true)}
                    >
                        <UserPlus />
                        Attach guest
                    </Button>
                )}
            </div>
            {page.guests.length === 0 ? (
                <p className="text-muted-foreground">No guests recorded.</p>
            ) : (
                <ul className="divide-y" aria-label="Reservation guests">
                    {page.guests.map((row, index) => (
                        <li
                            key={`${row.guestId ?? 'empty'}-${row.unitId ?? 'booker'}-${index}`}
                            className="flex flex-wrap items-start justify-between gap-3 py-3 first:pt-0 last:pb-0"
                        >
                            <div className="min-w-0 space-y-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    {row.guestId ? (
                                        <Link
                                            href={guestShow({
                                                property: params.property,
                                                guest: row.guestId,
                                            })}
                                            className="font-medium underline underline-offset-4 focus-visible:ring-2"
                                        >
                                            {row.name ??
                                                `Guest #${row.guestId}`}
                                        </Link>
                                    ) : (
                                        <span className="text-muted-foreground">
                                            Unassigned occupant
                                        </span>
                                    )}
                                    {row.isBooker && (
                                        <StatusBadge>Booker</StatusBadge>
                                    )}
                                    {row.isPrimary && (
                                        <StatusBadge tone="success">
                                            Primary
                                        </StatusBadge>
                                    )}
                                </div>
                                <p className="text-muted-foreground">
                                    {[
                                        row.unitLabel,
                                        row.phone,
                                        row.email,
                                        row.nationalityCode,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ') || 'No contact details'}
                                </p>
                            </div>
                            {manage &&
                                row.guestId !== null &&
                                row.unitId !== null &&
                                (row.unitStatus === 'confirmed' ||
                                    row.unitStatus === 'checked_in') && (
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={() =>
                                            setDetaching({
                                                unitId: row.unitId!,
                                                guestId: row.guestId!,
                                                name:
                                                    row.name ??
                                                    `Guest #${row.guestId}`,
                                            })
                                        }
                                    >
                                        <UserMinus />
                                        Remove
                                    </Button>
                                )}
                        </li>
                    ))}
                </ul>
            )}
            {attaching && (
                <AttachGuestDialog
                    detail={detail}
                    openUnits={openUnits}
                    onClose={() => setAttaching(false)}
                />
            )}
            {detaching && (
                <DetailConfirm
                    title="Remove guest from stay?"
                    description={`Remove ${detaching.name} from stay #${detaching.unitId}.`}
                    label="Remove guest"
                    action={detach({
                        ...params,
                        unit: detaching.unitId,
                        guestId: detaching.guestId,
                    })}
                    onClose={() => setDetaching(null)}
                />
            )}
        </Card>
    );
}

function AttachGuestDialog({
    detail,
    openUnits,
    onClose,
}: {
    detail: Detail;
    openUnits: App.Data.Reservations.ReservationUnitDetailData[];
    onClose: () => void;
}) {
    const [unitId, setUnitId] = useState(String(openUnits[0]?.id ?? ''));
    const form = useForm({ guest_id: '' });

    return (
        <DetailDialog
            title="Attach guest to stay"
            description="Enter an existing guest ID from this property to attach as an occupant."
            label="Attach guest"
            form={form}
            action={attach({ ...detail.params, unit: Number(unitId) })}
            fields={['guest_id']}
            disabled={!unitId || !form.data.guest_id.trim()}
            onClose={onClose}
        >
            <DetailField id="attach_unit_id" label="Stay">
                <EnumSelect
                    id="attach_unit_id"
                    value={unitId}
                    options={openUnits.map((unit) => ({
                        value: String(unit.id),
                        label: `#${unit.id} · ${unit.roomTypeName}${unit.assignedLabel ? ` (${unit.assignedLabel})` : ''}`,
                    }))}
                    onValueChange={setUnitId}
                />
            </DetailField>
            <DetailField
                id="guest_id"
                label="Guest ID"
                error={form.errors.guest_id}
            >
                <Input
                    id="guest_id"
                    inputMode="numeric"
                    required
                    placeholder="e.g. 42"
                    value={form.data.guest_id}
                    onChange={(e) => form.setData('guest_id', e.target.value)}
                />
            </DetailField>
        </DetailDialog>
    );
}
