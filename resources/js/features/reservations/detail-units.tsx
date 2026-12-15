import { Plus } from 'lucide-react';
import { useState } from 'react';
import { destroy as removeAddOn } from '@/actions/App/Http/Controllers/Reservations/ReservationUnitAddOnController';
import { destroy as removeUnit } from '@/actions/App/Http/Controllers/Reservations/ReservationUnitController';
import { Button } from '@/components/ui/button';
import { AddUnitDialog } from '@/features/reservations/add-unit-dialog';
import { CompanyDates } from '@/features/reservations/company-dates';
import type { Detail } from '@/features/reservations/detail-access';
import { DetailConfirm } from '@/features/reservations/detail-confirm';
import { UnitAddOnDialog } from '@/features/reservations/unit-add-on-dialog';
import {
    UnitCard,
    type UnitCardAction,
} from '@/features/reservations/unit-card';
import { UnitPartyDialog } from '@/features/reservations/unit-party-dialog';
import { UnitPolicyDialog } from '@/features/reservations/unit-policy-dialog';
import { UnitPriceDialog } from '@/features/reservations/unit-price-dialog';

type DialogState = { mode: 'add_unit' } | UnitCardAction;

export function DetailUnits({ detail }: { detail: Detail }) {
    const { page, options, params } = detail;
    const [dialog, setDialog] = useState<DialogState | null>(null);
    const close = () => setDialog(null);

    return (
        <section className="grid min-w-0 gap-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-semibold">Stay units</h2>
                {options && options.roomTypes.length > 0 && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => setDialog({ mode: 'add_unit' })}
                    >
                        <Plus />
                        Add unit
                    </Button>
                )}
            </div>
            {page.company && detail.manage && <CompanyDates detail={detail} />}
            {page.units.map((unit) => (
                <UnitCard
                    key={unit.id}
                    detail={detail}
                    unit={unit}
                    canRemoveUnit={page.units.length > 1}
                    onAction={setDialog}
                />
            ))}
            {dialog?.mode === 'add_unit' && (
                <AddUnitDialog detail={detail} onClose={close} />
            )}
            {dialog?.mode === 'party' && (
                <UnitPartyDialog
                    detail={detail}
                    unit={dialog.unit}
                    onClose={close}
                />
            )}
            {dialog?.mode === 'price' && (
                <UnitPriceDialog
                    detail={detail}
                    unit={dialog.unit}
                    onClose={close}
                />
            )}
            {dialog?.mode === 'add_on' && (
                <UnitAddOnDialog
                    detail={detail}
                    unit={dialog.unit}
                    onClose={close}
                />
            )}
            {(dialog?.mode === 'cancel' ||
                dialog?.mode === 'no_show' ||
                dialog?.mode === 'reinstate') && (
                <UnitPolicyDialog
                    detail={detail}
                    unit={dialog.unit}
                    mode={dialog.mode}
                    onClose={close}
                />
            )}
            {dialog?.mode === 'remove' && (
                <DetailConfirm
                    title={`Remove stay #${dialog.unit.id}?`}
                    description="Remove this stay unit from the reservation."
                    label="Remove unit"
                    action={removeUnit({ ...params, unit: dialog.unit.id })}
                    onClose={close}
                />
            )}
            {dialog?.mode === 'remove_addon' && (
                <DetailConfirm
                    title={`Remove ${dialog.name}?`}
                    description="Remove this scheduled add-on from the stay."
                    label="Remove add-on"
                    action={removeAddOn({
                        ...params,
                        unit: dialog.unit.id,
                        addOn: dialog.addOnId,
                    })}
                    onClose={close}
                />
            )}
        </section>
    );
}
